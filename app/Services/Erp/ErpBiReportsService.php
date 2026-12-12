<?php

namespace App\Services\Erp;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Relatórios da fase 2 do BI (/admin/bi), lidos do ERP Consoft (só leitura):
 *
 * - clientes():  histórico de compra por cliente, para achar quem sumiu;
 * - receber():   duplicatas em aberto (contas a receber);
 * - estoque():   produtos com saldo, última venda e giro (produtos parados).
 *
 * As regras de "o que é venda" são as mesmas do ErpSalesBiService: SAIDAS_SAI
 * não apagada, não cancelada (SITSAI N), tipo P/V (A = devolução) e fora os
 * desmembramentos.
 */
class ErpBiReportsService
{
    /** Clientes genéricos de balcão não entram na lista de "sumidos". */
    public const GENERIC_CLIENT_PREFIX = 'BALCAO';

    protected function cached(string $key, bool $fresh, \Closure $fn): array
    {
        $key = 'bi:erp:'.$key;
        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, now()->addMinutes(ErpSalesBiService::CACHE_MINUTES), $fn);
    }

    /** Filtro de "venda válida" sobre SAIDAS_SAI com alias `s`. */
    protected function salesWhere(): string
    {
        $w = "s.IS_DELETED = 'N' AND s.SITSAI <> 'N' AND s.TIPOSAI IN ('P','V')";
        if (ErpSalesBiService::EXCLUDE_DESMEMBRAMENTO) {
            $w .= " AND s.ORIGEM_VDA <> 'Desmembram'";
        }

        return $w;
    }

    /**
     * Uma linha por cliente que já comprou:
     * [cod, nome, primeira, ultima, pedidos, total, vendedor principal, saldo em aberto]
     */
    public function clientes(bool $fresh = false): array
    {
        return $this->cached('clientes', $fresh, function () {
            $erp = DB::connection('erp');
            $w = $this->salesWhere();

            $stats = $erp->select("SELECT s.CLIESAI cli, MIN(s.DATASAI) primeira, MAX(s.DATASAI) ultima,
                    COUNT(*) pedidos, SUM(s.VALOSAI) total
                FROM SAIDAS_SAI s WHERE $w GROUP BY s.CLIESAI");

            // Vendedor que mais atendeu cada cliente
            $vend = [];
            foreach ($erp->select("SELECT s.CLIESAI cli, s.VENDSAI ven, COUNT(*) n FROM SAIDAS_SAI s WHERE $w GROUP BY s.CLIESAI, s.VENDSAI") as $r) {
                $c = (int) $r->cli;
                if (! isset($vend[$c]) || $r->n > $vend[$c][1]) {
                    $vend[$c] = [(int) $r->ven, (int) $r->n];
                }
            }

            $saldo = collect($this->openDuplicatas())->groupBy(1)->map(fn ($g) => round($g->sum(6), 2));

            $nomes = $erp->table('CLIENTE_CLI')->where('IS_DELETED', 'N')->get(['CODCLI', 'NOMCLI', 'FANCLI'])
                ->keyBy(fn ($c) => (int) $c->CODCLI);

            $rows = [];
            foreach ($stats as $s) {
                $cod = (int) $s->cli;
                $n = $nomes[$cod] ?? null;
                $nome = $n ? trim((string) $n->NOMCLI) : "Cliente $cod";
                if (str_starts_with(mb_strtoupper($nome), self::GENERIC_CLIENT_PREFIX)) {
                    continue;
                }
                $rows[] = [
                    $cod,
                    $nome,
                    (string) $s->primeira,
                    (string) $s->ultima,
                    (int) $s->pedidos,
                    round((float) $s->total, 2),
                    $vend[$cod][0] ?? 0,
                    (float) ($saldo[$cod] ?? 0),
                ];
            }

            return ['rows' => $rows, 'vendedores' => $this->vendedores(), 'generated_at' => now()->toIso8601String()];
        });
    }

    /**
     * Duplicatas em aberto: [numero, cliente, nota, emissão, vencimento, valor, saldo, vendedor].
     *
     * Em aberto = saldo (VALODUP − VALOREC − DESCDUP) > 0. Duplicata quitada
     * por desconto (DESCDUP = valor) conta como baixada. Pagamento parcial no
     * Consoft reduz a duplicata original e gera outra com o resto (GERADUP),
     * então somar os saldos não duplica nada.
     */
    public function receber(bool $fresh = false): array
    {
        return $this->cached('receber', $fresh, function () {
            $dups = $this->openDuplicatas();

            $notas = array_values(array_unique(array_filter(array_column($dups, 2))));
            $vendPorNota = [];
            foreach (array_chunk($notas, 1000) as $chunk) {
                DB::connection('erp')->table('SAIDAS_SAI')->whereIn('NOTASAI', $chunk)
                    ->get(['NOTASAI', 'VENDSAI'])
                    ->each(function ($r) use (&$vendPorNota) { $vendPorNota[(int) $r->NOTASAI] = (int) $r->VENDSAI; });
            }

            $cliIds = array_values(array_unique(array_column($dups, 1)));
            $clientes = DB::connection('erp')->table('CLIENTE_CLI')->where('IS_DELETED', 'N')
                ->whereIn('CODCLI', $cliIds ?: [0])->pluck('NOMCLI', 'CODCLI')
                ->mapWithKeys(fn ($n, $k) => [(int) $k => trim((string) $n)])->all();

            $rows = array_map(fn ($d) => [
                $d[0], $d[1], $d[2], $d[3], $d[4], $d[5], $d[6], $vendPorNota[$d[2]] ?? 0,
            ], $dups);

            return [
                'rows' => $rows,
                'clientes' => $clientes,
                'vendedores' => $this->vendedores(),
                'generated_at' => now()->toIso8601String(),
            ];
        });
    }

    /** @return list<array{0:string,1:int,2:int,3:string,4:string,5:float,6:float}> */
    protected function openDuplicatas(): array
    {
        $rows = DB::connection('erp')->select("SELECT NUMEDUP, CLIEDUP, EMISDUP, VENCDUP, VALODUP,
                (VALODUP - VALOREC - DESCDUP) saldo
            FROM DUPLICAT_CLI
            WHERE IS_DELETED = 'N' AND (VALODUP - VALOREC - DESCDUP) > 0.009");

        return array_map(function ($r) {
            // NUMEDUP = "   3923 1" → nota 3923, parcela 1
            $num = preg_replace('/\s+/', ' ', trim((string) $r->NUMEDUP));
            $nota = (int) explode(' ', $num)[0];

            return [
                str_replace(' ', '/', $num),
                (int) $r->CLIEDUP,
                $nota,
                (string) $r->EMISDUP,
                (string) $r->VENCDUP,
                round((float) $r->VALODUP, 2),
                round((float) $r->saldo, 2),
            ];
        }, $rows);
    }

    /**
     * Produtos com estoque:
     * [cod, nome, marca, grupo, estoque total, {loja: qtd}, custo médio, última venda|null,
     *  peças vendidas 30d, peças vendidas 90d, última compra|null]
     */
    public function estoque(bool $fresh = false): array
    {
        return $this->cached('estoque', $fresh, function () {
            $erp = DB::connection('erp');

            $prods = $erp->table('PRODUTO_PRO')->where('IS_DELETED', 'N')->where('ESTOQUE', '>', 0)
                ->get(['CODPRO', 'NOMPRO', 'NOMELONG', 'MARCPRO', 'GRUPRO', 'ESTOQUE', 'CUSMED', 'ULTCOM']);

            $ids = $prods->pluck('CODPRO')->map(fn ($v) => (int) $v)->all();

            $porLoja = [];
            if ($ids) {
                $erp->table('LOCAL')->where('IS_DELETED', '<>', 'Y')->whereIn('PROLOC', $ids)
                    ->where('QUALOC', '<>', 0)
                    ->get(['PROLOC', 'LOCLOC', 'QUALOC'])
                    ->each(function ($r) use (&$porLoja) {
                        $porLoja[(int) $r->PROLOC][(int) $r->LOCLOC] = ($porLoja[(int) $r->PROLOC][(int) $r->LOCLOC] ?? 0) + (float) $r->QUALOC;
                    });
            }

            // Última venda e giro calculados das vendas (o PRODUTO_PRO.ULTVEN às vezes vem zerado)
            $w = $this->salesWhere();
            $giro = [];
            if ($ids) {
                $in = implode(',', $ids);
                foreach ($erp->select("SELECT p.PRSAI cod, MAX(s.DATASAI) ultima,
                        SUM(CASE WHEN s.DATASAI >= CURDATE() - INTERVAL 30 DAY THEN p.QUSAI ELSE 0 END) q30,
                        SUM(CASE WHEN s.DATASAI >= CURDATE() - INTERVAL 90 DAY THEN p.QUSAI ELSE 0 END) q90
                    FROM PROSAI_SAI p JOIN SAIDAS_SAI s ON s.NOTASAI = p.NFSAI
                    WHERE p.IS_DELETED = 'N' AND $w AND p.PRSAI IN ($in)
                    GROUP BY p.PRSAI") as $g) {
                    $giro[(int) $g->cod] = [(string) $g->ultima, (float) $g->q30, (float) $g->q90];
                }
            }

            $validDate = fn ($d) => ($d && $d > '1900-01-01') ? (string) $d : null;

            $rows = $prods->map(fn ($p) => [
                (int) $p->CODPRO,
                trim((string) $p->NOMELONG) ?: trim((string) $p->NOMPRO),
                (int) $p->MARCPRO,
                (int) $p->GRUPRO,
                (float) $p->ESTOQUE,
                (object) ($porLoja[(int) $p->CODPRO] ?? []),
                round((float) $p->CUSMED, 4),
                $giro[(int) $p->CODPRO][0] ?? null,
                $giro[(int) $p->CODPRO][1] ?? 0,
                $giro[(int) $p->CODPRO][2] ?? 0,
                $validDate($p->ULTCOM),
            ])->values()->all();

            $names = fn ($t, $k, $v) => $erp->table($t)->pluck($v, $k)->mapWithKeys(fn ($n, $c) => [(int) $c => trim((string) $n)])->all();

            return [
                'rows' => $rows,
                'marcas' => $names('MARCAS_MAR', 'CODMARC', 'NOMMARC'),
                'grupos' => $names('GRUPO', 'CODGRU', 'NOMGRU'),
                'lojas' => $names('LOJAS', 'CODEMP', 'NOMEMP'),
                'generated_at' => now()->toIso8601String(),
            ];
        });
    }

    protected function vendedores(): array
    {
        return DB::connection('erp')->table('VENDEDOR_VEN')->where('IS_DELETED', 'N')->pluck('NOMVEN', 'CODVEN')
            ->mapWithKeys(fn ($n, $k) => [(int) $k => trim((string) $n)])->all();
    }
}
