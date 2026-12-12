@extends('layouts.app')

@section('title', 'BI de Vendas')

@push('styles')
    @include('admin.bi.partials.style')
@endpush

@section('content')
<div class="page-content">
<div class="container-fluid">
<div class="bi" id="bi">

    {{-- Cabeçalho: período --}}
    <div class="bi-head">
        <div class="bi-crumb">
            <a href="{{ route('dashboard') }}">Dashboard</a><span>›</span><b>BI de Vendas</b>
        </div>
        <div class="bi-title">
            <h1>BI de Vendas</h1>
            <span class="bi-sub">ERP Consoft · valores em US$</span>

            <div class="bi-period">
                <div class="bi-presets" id="biPresets">
                    <button type="button" data-p="hoje">Hoje</button>
                    <button type="button" data-p="7d">7 dias</button>
                    <button type="button" data-p="30d">30 dias</button>
                    <button type="button" data-p="mes">Este mês</button>
                    <button type="button" data-p="mesant">Mês passado</button>
                    <button type="button" data-p="ano">Este ano</button>
                    <button type="button" data-p="tudo">Tudo</button>
                </div>
                <input type="date" id="biFrom" class="bi-in">
                <span class="bi-muted">até</span>
                <input type="date" id="biTo" class="bi-in">
                <button type="button" class="bi-btn" id="biRefresh" title="Lê o ERP de novo agora (sem cache)">↻ Atualizar</button>
            </div>
        </div>
        <div class="bi-status" id="biStatus"></div>
        <nav class="bi-tabs" id="biTabs">
            <button type="button" data-tab="vendas">📊 Vendas</button>
            <button type="button" data-tab="produtos">📦 Produtos: ABC e parados</button>
            <button type="button" data-tab="clientes">👤 Clientes sumidos</button>
            @if ($canSeeFinance)
                <button type="button" data-tab="receber">💰 A receber</button>
            @endif
        </nav>
    </div>

    {{-- Filtros --}}
    <div class="bi-filters">
        <label>Loja <select id="fLoja" class="bi-in"></select></label>
        <label>Vendedor <select id="fVendedor" class="bi-in"></select></label>
        <label>Marca <select id="fMarca" class="bi-in"></select></label>
        <label>Grupo <select id="fGrupo" class="bi-in"></select></label>
        <label>Tipo
            <select id="fTipo" class="bi-in">
                <option value="">Vendas − devoluções</option>
                <option value="PV">Só vendas</option>
                <option value="P">Só a prazo</option>
                <option value="V">Só à vista</option>
                <option value="A">Só devoluções</option>
            </select>
        </label>
        <label class="grow">Cliente
            <input id="fCliente" class="bi-in" list="dlClientes" placeholder="digite o nome…" autocomplete="off">
            <datalist id="dlClientes"></datalist>
        </label>
        <label class="grow">Produto
            <input id="fProduto" class="bi-in" list="dlProdutos" placeholder="digite o nome…" autocomplete="off">
            <datalist id="dlProdutos"></datalist>
        </label>
        <button type="button" class="bi-btn ghost" id="fLimpar">Limpar filtros</button>
    </div>

    <div class="bi-body" data-panel="vendas">
        {{-- Cartões --}}
        <div class="bi-kpis" id="biKpis"></div>

        {{-- Gráfico --}}
        <div class="bi-card">
            <div class="bi-card-h">
                <h2>Vendas no período</h2>
                <span class="bi-muted" id="biChartSub"></span>
                <div class="bi-seg" id="biChartGran" style="margin-left:auto">
                    <button type="button" data-g="auto" class="on">Auto</button>
                    <button type="button" data-g="dia">Dia</button>
                    <button type="button" data-g="semana">Semana</button>
                    <button type="button" data-g="mes">Mês</button>
                </div>
            </div>
            <div class="bi-chart"><canvas id="biChart"></canvas></div>
        </div>

        {{-- Rankings --}}
        <div class="bi-ranks">
            <div class="bi-card" data-rank="vendedor">
                <div class="bi-card-h"><h2>🏆 Vendedores</h2>
                    <a href="#" class="bi-link" data-open="vendedor">abrir na tabela →</a></div>
                <div class="bi-rank-body"></div>
            </div>
            <div class="bi-card" data-rank="produto">
                <div class="bi-card-h"><h2>📦 Produtos</h2>
                    <div class="bi-seg sm" data-rank-m="produto">
                        <button type="button" data-m="valor" class="on">US$</button>
                        <button type="button" data-m="qtd">Peças</button>
                    </div>
                    <a href="#" class="bi-link" data-open="produto">abrir na tabela →</a></div>
                <div class="bi-rank-body"></div>
            </div>
            <div class="bi-card" data-rank="cliente">
                <div class="bi-card-h"><h2>👤 Clientes</h2>
                    <a href="#" class="bi-link" data-open="cliente">abrir na tabela →</a></div>
                <div class="bi-rank-body"></div>
            </div>
            <div class="bi-card" data-rank="marca">
                <div class="bi-card-h"><h2>🏷️ Marcas</h2>
                    <a href="#" class="bi-link" data-open="marca">abrir na tabela →</a></div>
                <div class="bi-rank-body"></div>
            </div>
        </div>

        {{-- Tabela dinâmica --}}
        <div class="bi-card" id="biPivotCard">
            <div class="bi-card-h wrap">
                <h2>Tabela dinâmica</h2>
                <label>Linhas <select id="pRows" class="bi-in"></select></label>
                <label>Colunas <select id="pCols" class="bi-in"></select></label>
                <label>Valor <select id="pMeasure" class="bi-in"></select></label>
                <input id="pSearch" class="bi-in" placeholder="🔎 filtrar linhas…" autocomplete="off">
                <div style="margin-left:auto;display:flex;gap:6px">
                    <button type="button" class="bi-btn ghost" id="pPedidos" title="Lista todos os pedidos dos filtros atuais">Ver pedidos</button>
                    <button type="button" class="bi-btn" id="pExport">⬇ Excel</button>
                </div>
            </div>
            <div class="bi-hint">Clique no nome de uma linha (ou numa célula) para ver os pedidos. Clique no cabeçalho para ordenar.</div>
            <div class="bi-pivot-wrap"><table class="bi-table" id="pTable"></table></div>
            <div class="bi-hint" id="pNote"></div>
        </div>

        <div class="bi-foot">
            Faturamento = soma dos pedidos (SAIDAS_SAI.VALOSAI) a prazo e à vista, menos as devoluções; pedidos cancelados ficam de fora.
            @if ($canSeeMargin)
                A margem é <b>estimada</b>: o ERP não grava o custo na venda, então usa o custo médio <i>atual</i> do produto (CUSMED).
            @endif
        </div>
    </div>

    {{-- Produtos: curva ABC (período e filtros da aba Vendas) + parados --}}
    <div class="bi-body" data-panel="produtos" hidden>
        <div class="bi-card">
            <div class="bi-card-h wrap">
                <h2>Curva ABC</h2>
                <span class="bi-muted">produtos do período e filtros acima, por faturamento · A = 80% do faturamento, B = próximos 15%, C = últimos 5%</span>
                <button type="button" class="bi-btn" id="abcExport" style="margin-left:auto">⬇ Excel</button>
            </div>
            <div class="bi-chips" id="abcChips"></div>
            <div class="bi-pivot-wrap"><table class="bi-table" id="abcTable"></table></div>
        </div>

        <div class="bi-card">
            <div class="bi-card-h wrap">
                <h2>Estoque parado</h2>
                <label>Sem venda há
                    <select id="stDias" class="bi-in">
                        <option value="0">qualquer tempo (todo o estoque)</option>
                        <option value="15">15+ dias</option>
                        <option value="30">30+ dias</option>
                        <option value="60">60+ dias</option>
                        <option value="90">90+ dias</option>
                    </select>
                </label>
                <label>Loja <select id="stLoja" class="bi-in"></select></label>
                <input id="stBusca" class="bi-in" placeholder="🔎 produto ou marca…" autocomplete="off">
                <button type="button" class="bi-btn" id="stExport" style="margin-left:auto">⬇ Excel</button>
            </div>
            <div class="bi-chips" id="stChips"></div>
            <div class="bi-hint">Estoque atual do ERP. "Cobertura" = quantos dias o estoque dura no ritmo de venda dos últimos 90 dias.</div>
            <div class="bi-pivot-wrap"><table class="bi-table" id="stTable"></table></div>
        </div>
    </div>

    {{-- Clientes sumidos --}}
    <div class="bi-body" data-panel="clientes" hidden>
        <div class="bi-card">
            <div class="bi-card-h wrap">
                <h2>Clientes sumidos</h2>
                <label>Sem comprar há
                    <select id="clDias" class="bi-in">
                        <option value="15">15+ dias</option>
                        <option value="30">30+ dias</option>
                        <option value="45">45+ dias</option>
                        <option value="60">60+ dias</option>
                        <option value="90">90+ dias</option>
                        <option value="0">todos os clientes</option>
                    </select>
                </label>
                <label>Mín. pedidos
                    <select id="clMin" class="bi-in">
                        <option value="1">1</option><option value="2">2</option><option value="3">3</option><option value="5">5</option><option value="10">10</option>
                    </select>
                </label>
                <label>Vendedor <select id="clVend" class="bi-in"></select></label>
                <label title="Só quem está sem comprar há bem mais tempo do que o costume dele"><input type="checkbox" id="clAtraso"> só fora do costume</label>
                <input id="clBusca" class="bi-in" placeholder="🔎 cliente…" autocomplete="off">
                <button type="button" class="bi-btn" id="clExport" style="margin-left:auto">⬇ Excel</button>
            </div>
            <div class="bi-chips" id="clChips"></div>
            <details class="bi-msg">
                <summary>✏️ Mensagem do WhatsApp</summary>
                <textarea id="clMsg" class="bi-in" rows="3"></textarea>
                <div class="bi-hint" style="padding:2px 0 0">Use {nome}, {dias} e {vendedor}. O botão 💬 abre o WhatsApp com a mensagem pronta; quem envia é você.</div>
            </details>
            <div class="bi-pivot-wrap"><table class="bi-table" id="clTable"></table></div>
        </div>
    </div>

    @if ($canSeeFinance)
    {{-- Contas a receber --}}
    <div class="bi-body" data-panel="receber" hidden>
        <div class="bi-kpis" id="rcKpis"></div>
        <div class="bi-card">
            <div class="bi-card-h wrap">
                <h2>Duplicatas em aberto</h2>
                <div class="bi-seg" id="rcModo">
                    <button type="button" data-m="cliente" class="on">Por cliente</button>
                    <button type="button" data-m="dup">Por duplicata</button>
                </div>
                <label>Vendedor <select id="rcVend" class="bi-in"></select></label>
                <label><input type="checkbox" id="rcVencidas"> só vencidas</label>
                <input id="rcBusca" class="bi-in" placeholder="🔎 cliente…" autocomplete="off">
                <button type="button" class="bi-btn" id="rcExport" style="margin-left:auto">⬇ Excel</button>
            </div>
            <div class="bi-pivot-wrap"><table class="bi-table" id="rcTable"></table></div>
        </div>
    </div>
    @endif
</div>
</div>
</div>

{{-- Detalhe: pedidos → itens --}}
<div class="modal fade" id="biDrill" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content bi bi-modal">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="dTitle">Pedidos</h5>
                    <div class="bi-muted" id="dSub"></div>
                </div>
                <div style="margin-left:auto;display:flex;gap:6px;align-items:center">
                    <button type="button" class="bi-btn" id="dExport">⬇ Excel</button>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
            </div>
            <div class="modal-body" style="padding:0">
                <table class="bi-table" id="dTable"></table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/libs/chart.js/chart.umd.js') }}"></script>
<script>
window.BI_CFG = {
    dataUrl: @json(route('admin.bi.data')),
    exportUrl: @json(route('admin.bi.export')),
    csrf: @json(csrf_token()),
    margin: @json($canSeeMargin),
    finance: @json($canSeeFinance),
    clientesUrl: @json(route('admin.bi.clientes')),
    telefoneUrl: @json(route('admin.bi.clientes.telefone', ['erpCode' => '__COD__'])),
    estoqueUrl: @json(route('admin.bi.estoque')),
    receberUrl: @json($canSeeFinance ? route('admin.bi.receber') : null),
};
</script>
@include('admin.bi.partials.script')
@include('admin.bi.partials.script-extras')
@endpush

@if ($canChat)
    @push('scripts')
        @include('admin.bi.partials.chat')
    @endpush
@endif
