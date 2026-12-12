<?php

namespace App\Services\Erp;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * "Perguntar ao BI": o usuário escreve em português ("se eu quiser faturar 1M
 * mês que vem, qual o melhor caminho?") e a IA responde com base num RESUMO dos
 * dados do ERP montado aqui — histórico mês a mês, mês atual, mix por produto/
 * marca/grupo/vendedor/loja, clientes que sumiram e estoque.
 *
 * A IA não acessa o ERP: só vê o resumo, então toda resposta parte desses números.
 */
class ErpBiChatService
{
    /** Meses de histórico mandados à IA. */
    public const MONTHS = 24;

    /** Janela "recente" (dias) para mix, ranking e comparação. */
    public const RECENT_DAYS = 90;

    public function __construct(
        protected ErpSalesBiService $sales,
        protected ErpBiReportsService $reports,
    ) {}

    /**
     * @param  list<array{role:string, content:string}>  $history  conversa até aqui (sem a pergunta nova)
     * @return array{answer:string, usage:array|null}
     */
    public function ask(string $question, array $history, bool $withCost): array
    {
        $context = $this->context($withCost);

        $messages = [
            ['role' => 'system', 'content' => $this->systemPrompt($withCost)],
            ['role' => 'system', 'content' => "DADOS DO ERP (JSON, valores em US\$):\n".json_encode($context, JSON_UNESCAPED_UNICODE)],
        ];
        foreach (array_slice($history, -12) as $m) {
            $messages[] = ['role' => $m['role'] === 'assistant' ? 'assistant' : 'user', 'content' => mb_substr($m['content'], 0, 6000)];
        }
        $messages[] = ['role' => 'user', 'content' => $question];

        $response = Http::withToken((string) config('services.openai.key'))
            ->timeout(120)
            ->post('https://api.openai.com/v1/chat/completions', [
                'model' => config('services.openai.bi_model') ?: config('services.openai.model'),
                'max_tokens' => (int) config('services.openai.bi_max_tokens', 2500),
                'temperature' => 0.3,
                'messages' => $messages,
            ]);

        if ($response->failed()) {
            throw new \RuntimeException('OpenAI: '.$response->json('error.message', 'HTTP '.$response->status()));
        }

        return [
            'answer' => (string) $response->json('choices.0.message.content'),
            'usage' => $response->json('usage'),
        ];
    }

    protected function systemPrompt(bool $withCost): string
    {
        $today = CarbonImmutable::today();

        return implode("\n", array_filter([
            'Você é o analista comercial de uma distribuidora de eletrônicos (Paraguai). Responde perguntas do dono sobre vendas, metas e projeções.',
            "Hoje é {$today->format('d/m/Y')}. Valores em US\$ (dólar). \"1M\" ou \"1m\" = US\$ 1.000.000.",
            'Use SOMENTE os números do JSON de dados. Não invente produtos, clientes ou valores. Se faltar dado para responder, diga qual.',
            'Projeções: mostre a conta (base usada, média, tendência, sazonalidade do mesmo mês no ano anterior) e dê um intervalo (pessimista / provável / otimista).',
            'Metas ("quero faturar X"): compare com o histórico (maior mês já feito, média recente, crescimento necessário em %) e diga com franqueza se é realista.',
            'Depois monte caminhos concretos e QUANTIFICADOS para chegar lá, combinando alavancas: reativar clientes sumidos (cite os maiores pelo nome e quanto compravam), aumentar o ticket médio, mais pedidos por cliente ativo, vendedores, marcas/grupos que estão crescendo, produtos com giro alto (e se há estoque para sustentar), girar estoque parado. Mostre quanto cada alavanca soma até a meta e recomende a melhor combinação.',
            'Aponte riscos: estoque insuficiente nos produtos que mais vendem, dependência de poucos clientes, queda de margem.',
            $withCost
                ? 'A margem é ESTIMADA (custo médio atual do produto, não o custo da época da venda). Leve a margem em conta: faturar mais com margem pior pode não valer.'
                : 'Você não tem acesso a custo nem margem; não comente lucratividade.',
            'Responda em português do Brasil, direto ao ponto, em markdown: títulos curtos, tabelas pequenas, listas. Números com separador de milhar (ex.: US$ 1.250.000). Sem enrolação.',
            'Notas sobre os dados: "mes_atual" está incompleto (parcial até hoje). "fat" = faturamento líquido (vendas − devoluções). "ticket" = faturamento ÷ pedidos.',
        ]));
    }

    /**
     * Resumo compacto dos dados. Fica em cache alguns minutos (o ERP é remoto
     * e a mesma conversa faz várias perguntas seguidas).
     */
    public function context(bool $withCost): array
    {
        return Cache::remember(
            'bi:chat:context:'.($withCost ? 'c' : 'n'),
            now()->addMinutes(ErpSalesBiService::CACHE_MINUTES * 2),
            fn () => $this->buildContext($withCost)
        );
    }

    protected function buildContext(bool $withCost): array
    {
        $today = CarbonImmutable::today();
        $from = $today->startOfMonth()->subMonths(self::MONTHS);
        $facts = $this->sales->facts($from, $today);

        $orders = $facts['orders'];
        $items = $facts['items'];
        $dims = $facts['dims'];

        $recentFrom = $today->subDays(self::RECENT_DAYS - 1)->toDateString();
        $prevFrom = $today->subDays(self::RECENT_DAYS * 2 - 1)->toDateString();
        $lostCut = $today->subDays(60)->toDateString();
        $yearAgo = $today->subYear()->toDateString();

        // ── Mês a mês ──
        $months = [];
        $lastBuy = [];          // cliente → última compra
        $cli12m = [];           // cliente → fat 12 meses
        $cliOrders12m = [];
        $recentCli = [];        // cliente → [fat, pedidos] 90d
        $byDim = ['vendedor' => [], 'loja' => []];

        foreach ($orders as $o) {
            [$nota, $date, $tipo, $loja, $vend, $cli, $total] = $o;
            $date = substr($date, 0, 10);
            $ym = substr($date, 0, 7);
            $m = &$months[$ym];
            $m ??= ['fat' => 0, 'pedidos' => 0, 'devol' => 0, 'cli' => []];
            $m['fat'] += $total;
            if ($tipo === 'A') {
                $m['devol'] += -$total;
            } else {
                $m['pedidos']++;
                $m['cli'][$cli] = true;
                $lastBuy[$cli] = max($lastBuy[$cli] ?? '', $date);
            }
            unset($m);

            if ($date >= $yearAgo) {
                $cli12m[$cli] = ($cli12m[$cli] ?? 0) + $total;
                if ($tipo !== 'A') {
                    $cliOrders12m[$cli] = ($cliOrders12m[$cli] ?? 0) + 1;
                }
            }

            $win = $date >= $recentFrom ? 'r' : ($date >= $prevFrom ? 'p' : null);
            if ($win) {
                foreach (['vendedor' => $vend, 'loja' => $loja] as $d => $k) {
                    $byDim[$d][$k][$win] = ($byDim[$d][$k][$win] ?? 0) + $total;
                }
                if ($win === 'r') {
                    $recentCli[$cli][0] = ($recentCli[$cli][0] ?? 0) + $total;
                    $recentCli[$cli][1] = ($recentCli[$cli][1] ?? 0) + ($tipo === 'A' ? 0 : 1);
                }
            }
        }

        // Margem por mês e mix por produto/marca/grupo (pelos itens)
        $monthCost = [];
        $prod = [];
        $mix = ['marca' => [], 'grupo' => []];
        foreach ($items as [$idx, $cod, $qtd, $valor, $custo]) {
            $date = substr($orders[$idx][1], 0, 10);
            $ym = substr($date, 0, 7);
            if ($custo !== null) {
                $monthCost[$ym][0] = ($monthCost[$ym][0] ?? 0) + $valor;
                $monthCost[$ym][1] = ($monthCost[$ym][1] ?? 0) + $custo;
            }

            $win = $date >= $recentFrom ? 'r' : ($date >= $prevFrom ? 'p' : null);
            if (! $win) {
                continue;
            }
            $p = $dims['produtos'][$cod] ?? ["Produto $cod", 0, 0];
            $prod[$cod][$win.'f'] = ($prod[$cod][$win.'f'] ?? 0) + $valor;
            $prod[$cod][$win.'q'] = ($prod[$cod][$win.'q'] ?? 0) + $qtd;
            if ($win === 'r' && $custo !== null) {
                $prod[$cod]['cv'] = ($prod[$cod]['cv'] ?? 0) + $valor;
                $prod[$cod]['cc'] = ($prod[$cod]['cc'] ?? 0) + $custo;
            }
            foreach (['marca' => $p[1], 'grupo' => $p[2]] as $d => $k) {
                $mix[$d][$k][$win] = ($mix[$d][$k][$win] ?? 0) + $valor;
                if ($win === 'r' && $custo !== null) {
                    $mix[$d][$k]['cv'] = ($mix[$d][$k]['cv'] ?? 0) + $valor;
                    $mix[$d][$k]['cc'] = ($mix[$d][$k]['cc'] ?? 0) + $custo;
                }
            }
        }

        $marginPct = fn ($v, $c) => $v > 0 ? round(($v - $c) / $v * 100, 1) : null;

        ksort($months);
        $mensal = [];
        foreach ($months as $ym => $m) {
            $row = [
                'mes' => $ym,
                'fat' => round($m['fat']),
                'pedidos' => $m['pedidos'],
                'clientes' => count($m['cli']),
                'ticket' => $m['pedidos'] ? round($m['fat'] / $m['pedidos']) : null,
                'devol' => round($m['devol']),
            ];
            if ($withCost && isset($monthCost[$ym])) {
                $row['margem_pct'] = $marginPct(...$monthCost[$ym]);
            }
            $mensal[] = $row;
        }

        // ── Mês atual ──
        $ymNow = $today->format('Y-m');
        $cur = $months[$ymNow] ?? ['fat' => 0, 'pedidos' => 0, 'cli' => []];
        $diasPassados = $today->day;
        $diasMes = $today->daysInMonth;
        $mesAtual = [
            'mes' => $ymNow,
            'dias_passados' => $diasPassados,
            'dias_no_mes' => $diasMes,
            'fat_ate_hoje' => round($cur['fat']),
            'pedidos_ate_hoje' => $cur['pedidos'],
            'projecao_linear' => round($cur['fat'] / max(1, $diasPassados) * $diasMes),
            'mesmo_mes_ano_passado' => round($months[$today->subYear()->format('Y-m')]['fat'] ?? 0),
            'proximo_mes_ano_passado' => round($months[$today->addMonthNoOverflow()->subYear()->format('Y-m')]['fat'] ?? 0),
        ];

        $fechados = array_values(array_filter($mensal, fn ($r) => $r['mes'] !== $ymNow));
        $maior = $fechados ? array_reduce($fechados, fn ($a, $r) => ! $a || $r['fat'] > $a['fat'] ? $r : $a) : null;

        // ── Rankings da janela recente ──
        $dimName = fn (string $d, $k) => match ($d) {
            'vendedor' => $dims['vendedores'][$k] ?? "Vendedor $k",
            'loja' => $dims['lojas'][$k] ?? "Loja $k",
            'marca' => $dims['marcas'][$k] ?? "Marca $k",
            'grupo' => $dims['grupos'][$k] ?? "Grupo $k",
        };
        $rank = function (string $d, array $rows, int $limit) use ($dimName, $withCost, $marginPct) {
            $tot = array_sum(array_map(fn ($r) => $r['r'] ?? 0, $rows)) ?: 1;
            $out = [];
            foreach ($rows as $k => $r) {
                $row = [
                    'nome' => $dimName($d, $k),
                    'fat_90d' => round($r['r'] ?? 0),
                    'fat_90d_anterior' => round($r['p'] ?? 0),
                    'part_pct' => round(($r['r'] ?? 0) / $tot * 100, 1),
                ];
                if ($withCost && isset($r['cv'])) {
                    $row['margem_pct'] = $marginPct($r['cv'], $r['cc']);
                }
                $out[] = $row;
            }
            usort($out, fn ($a, $b) => $b['fat_90d'] <=> $a['fat_90d']);

            return array_slice($out, 0, $limit);
        };

        $produtos = [];
        foreach ($prod as $cod => $r) {
            if ($cod === 0) {
                continue;
            }
            $row = [
                'cod' => $cod,
                'nome' => $dims['produtos'][$cod][0] ?? "Produto $cod",
                'qtd_90d' => round($r['rq'] ?? 0),
                'fat_90d' => round($r['rf'] ?? 0),
                'fat_90d_anterior' => round($r['pf'] ?? 0),
                'preco_medio' => ($r['rq'] ?? 0) > 0 ? round($r['rf'] / $r['rq'], 2) : null,
            ];
            if ($withCost && isset($r['cv'])) {
                $row['margem_pct'] = $marginPct($r['cv'], $r['cc']);
            }
            $produtos[] = $row;
        }
        usort($produtos, fn ($a, $b) => $b['fat_90d'] <=> $a['fat_90d']);

        $cliName = fn ($k) => $dims['clientes'][$k] ?? "Cliente $k";

        uasort($recentCli, fn ($a, $b) => $b[0] <=> $a[0]);
        $topClientes = [];
        foreach (array_slice($recentCli, 0, 25, true) as $k => [$fat, $ped]) {
            $topClientes[] = ['cliente' => $cliName($k), 'fat_90d' => round($fat), 'pedidos_90d' => $ped];
        }

        // Clientes que compravam (12 meses) e não compram há 60+ dias
        $sumidos = [];
        foreach ($cli12m as $k => $fat) {
            if ($fat <= 0 || ($lastBuy[$k] ?? '') >= $lostCut) {
                continue;
            }
            $sumidos[] = [
                'cliente' => $cliName($k),
                'fat_12m' => round($fat),
                'pedidos_12m' => $cliOrders12m[$k] ?? 0,
                'ultima_compra' => $lastBuy[$k] ?? null,
            ];
        }
        usort($sumidos, fn ($a, $b) => $b['fat_12m'] <=> $a['fat_12m']);

        $ativos90 = count(array_filter($recentCli, fn ($r) => $r[1] > 0));
        $fat90 = array_sum(array_column($recentCli, 0));
        $top10 = array_sum(array_map(fn ($r) => $r[0], array_slice($recentCli, 0, 10)));

        return [
            'gerado_em' => now()->toDateTimeString(),
            'historico_desde' => $from->toDateString(),
            'mensal' => $mensal,
            'maior_mes' => $maior ? ['mes' => $maior['mes'], 'fat' => $maior['fat']] : null,
            'mes_atual' => $mesAtual,
            'ultimos_90d' => [
                'fat' => round($fat90),
                'clientes_ativos' => $ativos90,
                'concentracao_top10_clientes_pct' => $fat90 > 0 ? round($top10 / $fat90 * 100, 1) : null,
                'por_vendedor' => $rank('vendedor', $byDim['vendedor'], 20),
                'por_loja' => $rank('loja', $byDim['loja'], 10),
                'por_marca' => $rank('marca', $mix['marca'], 20),
                'por_grupo' => $rank('grupo', $mix['grupo'], 20),
                'top_produtos' => array_slice($produtos, 0, 40),
                'top_clientes' => $topClientes,
            ],
            'clientes_sumidos' => [
                'regra' => 'compraram nos últimos 12 meses e não compram há 60+ dias',
                'total' => count($sumidos),
                'fat_12m_somado' => round(array_sum(array_column($sumidos, 'fat_12m'))),
                'maiores' => array_slice($sumidos, 0, 30),
            ],
            'estoque' => $this->stockSummary($withCost),
        ];
    }

    /** Estoque: parado (capital empatado) e em risco de ruptura. */
    protected function stockSummary(bool $withCost): ?array
    {
        try {
            $data = $this->reports->estoque();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        $rows = array_map(fn ($r) => [
            'nome' => $r[1],
            'estoque' => round($r[4]),
            'vendidos_30d' => round($r[8]),
            'vendidos_90d' => round($r[9]),
            'ultima_venda' => $r[7],
            'dias_cobertura' => $r[9] > 0 ? (int) round($r[4] / ($r[9] / 90)) : null,
            'valor_custo' => round($r[4] * $r[6]),
        ], $data['rows']);

        $strip = fn (array $list) => $withCost ? $list : array_map(fn ($r) => array_diff_key($r, ['valor_custo' => 1]), $list);

        $parado = array_filter($rows, fn ($r) => $r['vendidos_90d'] <= 0 || ($r['dias_cobertura'] ?? 0) > 180);
        usort($parado, fn ($a, $b) => $b['valor_custo'] <=> $a['valor_custo']);

        $ruptura = array_filter($rows, fn ($r) => $r['vendidos_30d'] > 0 && $r['dias_cobertura'] !== null && $r['dias_cobertura'] < 30);
        usort($ruptura, fn ($a, $b) => $b['vendidos_30d'] <=> $a['vendidos_30d']);

        $out = [
            'produtos_com_estoque' => count($rows),
            'parado_ou_cobertura_180d_mais' => $strip(array_slice($parado, 0, 25)),
            'risco_ruptura_menos_30d' => $strip(array_slice($ruptura, 0, 25)),
        ];
        if ($withCost) {
            $out['valor_total_custo'] = round(array_sum(array_column($rows, 'valor_custo')));
            $out['valor_parado_custo'] = round(array_sum(array_column($parado, 'valor_custo')));
        }

        return $out;
    }
}
