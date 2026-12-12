<?php

namespace App\Services\Erp;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Dados de vendas do ERP (Consoft) para a tela de BI (/admin/bi).
 *
 * Só leitura, na conexão `erp`. Como o volume é pequeno (alguns milhares de
 * itens), o servidor devolve os fatos crus do período — pedidos e itens — e
 * toda a agregação (cartões, rankings, tabela dinâmica, detalhamento) é feita
 * no navegador, o que deixa filtros e pivô instantâneos.
 *
 * Como o Consoft guarda uma venda:
 *
 * - SAIDAS_SAI é o cabeçalho do pedido: NOTASAI (número), DATASAI, VENDSAI
 *   (VENDEDOR_VEN.CODVEN), CLIESAI (CLIENTE_CLI.CODCLI), LOJASAI
 *   (LOJAS.CODEMP), VALOSAI (total em US$).
 *     TIPOSAI: P = a prazo, V = à vista, A = devolução.
 *     SITSAI:  N = cancelado (fica de fora).
 * - PROSAI_SAI são os itens: NFSAI → NOTASAI, PRSAI → PRODUTO_PRO.CODPRO,
 *   QUSAI (quantidade) e CUSAI (preço unitário efetivo — apesar do nome, NÃO é
 *   custo: QUSAI × CUSAI fecha com o VALOSAI do pedido).
 * - O custo não fica gravado na venda: a margem usa PRODUTO_PRO.CUSMED (custo
 *   médio ATUAL do produto), por isso é uma margem estimada.
 */
class ErpSalesBiService
{
    /** Minutos que um período fica em cache (o ERP é remoto). */
    public const CACHE_MINUTES = 5;

    /**
     * Pedidos com ORIGEM_VDA = 'Desmembram' não têm itens e repetem o valor de
     * outro pedido do mesmo cliente (desmembramento financeiro). Contá-los
     * duplicaria o faturamento, então ficam de fora.
     */
    public const EXCLUDE_DESMEMBRAMENTO = true;

    /**
     * Fatos do período [from, to], no formato compacto que a tela consome.
     *
     * @return array{
     *   from:string, to:string, generated_at:string,
     *   orders: list<array{0:int,1:string,2:string,3:int,4:int,5:int,6:float}>,
     *   items: list<array{0:int,1:int,2:float,3:float,4:float|null}>,
     *   dims: array<string, array<int|string, mixed>>
     * }
     */
    public function facts(CarbonImmutable $from, CarbonImmutable $to, bool $fresh = false): array
    {
        $key = 'bi:erp:facts:'.$from->toDateString().':'.$to->toDateString();

        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, now()->addMinutes(self::CACHE_MINUTES), fn () => $this->load($from, $to));
    }

    protected function load(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $erp = DB::connection('erp');

        $orders = $erp->table('SAIDAS_SAI')
            ->where('IS_DELETED', 'N')
            ->where('SITSAI', '<>', 'N')
            ->whereIn('TIPOSAI', ['P', 'V', 'A'])
            ->whereBetween('DATASAI', [$from->toDateString(), $to->toDateString()])
            ->when(self::EXCLUDE_DESMEMBRAMENTO, fn ($q) => $q->where('ORIGEM_VDA', '<>', 'Desmembram'))
            ->orderBy('DATASAI')->orderBy('NOTASAI')
            ->get(['NOTASAI', 'DATASAI', 'TIPOSAI', 'LOJASAI', 'VENDSAI', 'CLIESAI', 'VALOSAI']);

        $notas = $orders->pluck('NOTASAI')->map(fn ($n) => (int) $n)->all();

        $items = collect();
        foreach (array_chunk($notas, 1000) as $chunk) {
            $items = $items->concat(
                $erp->table('PROSAI_SAI')
                    ->where('IS_DELETED', 'N')
                    ->whereIn('NFSAI', $chunk)
                    ->get(['NFSAI', 'PRSAI', 'QUSAI', 'CUSAI'])
            );
        }

        $products = $erp->table('PRODUTO_PRO')
            ->get(['CODPRO', 'NOMPRO', 'NOMELONG', 'MARCPRO', 'GRUPRO', 'CUSMED'])
            ->keyBy(fn ($p) => (int) $p->CODPRO);

        $itemsByNota = $items->groupBy(fn ($i) => (int) $i->NFSAI);

        $outOrders = [];
        $outItems = [];

        foreach ($orders as $idx => $o) {
            $nota = (int) $o->NOTASAI;
            $tipo = trim((string) $o->TIPOSAI);
            $sign = $tipo === 'A' ? -1 : 1;
            $total = round((float) $o->VALOSAI, 2);

            $outOrders[] = [
                $nota,
                (string) $o->DATASAI,
                $tipo,
                (int) $o->LOJASAI,
                (int) $o->VENDSAI,
                (int) $o->CLIESAI,
                $sign * $total,
            ];

            $its = $itemsByNota->get($nota, collect());
            $sumItems = $its->sum(fn ($i) => (float) $i->QUSAI * (float) $i->CUSAI);

            if ($its->isEmpty() || $sumItems <= 0) {
                // Pedido sem itens (raro): entra no faturamento com produto 0
                // ("sem itens") e custo desconhecido.
                $outItems[] = [$idx, 0, 0.0, $sign * $total, null];

                continue;
            }

            // Rateia o total do pedido entre os itens: os itens somam o VALOSAI
            // e o faturamento por produto bate com o por pedido.
            $factor = $total / $sumItems;

            foreach ($its as $i) {
                $cod = (int) $i->PRSAI;
                $qtd = (float) $i->QUSAI;
                $valor = $qtd * (float) $i->CUSAI * $factor;
                $cusmed = (float) ($products[$cod]->CUSMED ?? 0);

                $outItems[] = [
                    $idx,
                    $cod,
                    $sign * $qtd,
                    round($sign * $valor, 2),
                    $cusmed > 0 ? round($sign * $qtd * $cusmed, 2) : null,
                ];
            }
        }

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'generated_at' => now()->toIso8601String(),
            'orders' => $outOrders,
            'items' => $outItems,
            'dims' => $this->dims($orders, $items, $products),
        ];
    }

    /**
     * Dicionários de nomes, só com o que aparece no período.
     */
    protected function dims($orders, $items, $products): array
    {
        $erp = DB::connection('erp');

        $venIds = $orders->pluck('VENDSAI')->map(fn ($v) => (int) $v)->unique()->values();
        $cliIds = $orders->pluck('CLIESAI')->map(fn ($v) => (int) $v)->unique()->values();
        $proIds = $items->pluck('PRSAI')->map(fn ($v) => (int) $v)->unique()->values();

        $vendedores = $erp->table('VENDEDOR_VEN')->where('IS_DELETED', 'N')
            ->whereIn('CODVEN', $venIds->all())->pluck('NOMVEN', 'CODVEN')
            ->mapWithKeys(fn ($n, $k) => [(int) $k => trim((string) $n)])->all();

        $clientes = [];
        foreach (array_chunk($cliIds->all(), 1000) as $chunk) {
            $erp->table('CLIENTE_CLI')->where('IS_DELETED', 'N')->whereIn('CODCLI', $chunk)
                ->get(['CODCLI', 'NOMCLI', 'FANCLI'])
                ->each(function ($c) use (&$clientes) {
                    $nome = trim((string) $c->NOMCLI);
                    $fan = trim((string) $c->FANCLI);
                    $clientes[(int) $c->CODCLI] = $fan !== '' && strcasecmp($fan, $nome) !== 0 ? "$nome ($fan)" : $nome;
                });
        }

        $produtos = [0 => ['(pedido sem itens)', 0, 0]];
        foreach ($proIds as $id) {
            $p = $products[$id] ?? null;
            $produtos[$id] = [
                // NOMELONG é o nome completo ("IPHONE 17 256GB LL BLACK"); o
                // NOMPRO costuma ser só a cor e repete entre modelos.
                $p ? (trim((string) $p->NOMELONG) ?: trim((string) $p->NOMPRO)) : "Produto $id",
                $p ? (int) $p->MARCPRO : 0,
                $p ? (int) $p->GRUPRO : 0,
            ];
        }

        $marcas = $erp->table('MARCAS_MAR')->where('IS_DELETED', 'N')->pluck('NOMMARC', 'CODMARC')
            ->mapWithKeys(fn ($n, $k) => [(int) $k => trim((string) $n)])->all();
        $grupos = $erp->table('GRUPO')->where('IS_DELETED', 'N')->pluck('NOMGRU', 'CODGRU')
            ->mapWithKeys(fn ($n, $k) => [(int) $k => trim((string) $n)])->all();
        $lojas = $erp->table('LOJAS')->pluck('NOMEMP', 'CODEMP')
            ->mapWithKeys(fn ($n, $k) => [(int) $k => trim((string) $n)])->all();

        return compact('vendedores', 'clientes', 'produtos', 'marcas', 'grupos', 'lojas');
    }
}
