<script>
/*
 * BI de Vendas — toda a agregação roda aqui, em cima dos fatos que
 * /admin/bi/data devolve (ver ErpSalesBiService):
 *   orders[i] = [nota, 'YYYY-MM-DD', tipo P|V|A, loja, vendedor, cliente, total(±)]
 *   items[j]  = [orderIdx, produto, qtd(±), valor(±), custo(±)|null]
 * Devoluções (A) já chegam com sinal negativo.
 */
(function () {
    const CFG = window.BI_CFG;
    const $ = (s, r = document) => r.querySelector(s);
    const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
    const LS = 'bi.state.v1';

    const TIPOS = { P: 'A prazo', V: 'À vista', A: 'Devolução' };
    const MESES = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

    let D = null;          // resposta do servidor
    let chart = null;
    let drillRows = [];    // linhas do modal (para exportar)
    let pivotView = null;  // última tabela dinâmica montada (para exportar)

    const saved = (() => { try { return JSON.parse(localStorage.getItem(LS)) || {}; } catch (e) { return {}; } })();
    const S = Object.assign({
        preset: 'mes', from: null, to: null,
        f: { loja: '', vendedor: '', marca: '', grupo: '', tipo: '', cliente: '', produto: '' },
        p: { rows: 'vendedor', cols: '', measure: 'valor', sort: 'measure', asc: false, search: '' },
        gran: 'auto', rankProduto: 'valor',
    }, saved);
    S.f = Object.assign({ loja: '', vendedor: '', marca: '', grupo: '', tipo: '', cliente: '', produto: '' }, saved.f || {});
    S.p = Object.assign({ rows: 'vendedor', cols: '', measure: 'valor', sort: 'measure', asc: false, search: '' }, saved.p || {});
    const persist = () => localStorage.setItem(LS, JSON.stringify(S));

    /* ---------- formatação ---------- */
    const nf2 = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const nf0 = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 0 });
    const nf1 = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
    const money = v => 'US$ ' + nf2.format(v || 0);
    const moneyShort = v => {
        const a = Math.abs(v);
        if (a >= 1e6) return 'US$ ' + nf2.format(v / 1e6) + ' mi';
        if (a >= 1e4) return 'US$ ' + nf1.format(v / 1e3) + ' mil';
        return money(v);
    };
    const qty = v => nf0.format(v || 0);
    const pct = v => (v == null || !isFinite(v)) ? '—' : nf1.format(v * 100) + '%';
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const dBR = s => s.slice(8, 10) + '/' + s.slice(5, 7) + '/' + s.slice(0, 4);
    const iso = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    const parse = s => new Date(s + 'T00:00:00');
    const weekKey = s => { const d = parse(s); d.setDate(d.getDate() - (d.getDay() + 6) % 7); return iso(d); };

    /* ---------- dimensões ---------- */
    const nameOf = (dict, k, fb) => (D.dims[dict] && D.dims[dict][k]) || (k ? fb + ' ' + k : fb);
    const prod = k => D.dims.produtos[k] || ['Produto ' + k, 0, 0];

    const DIMS = {
        vendedor: { label: 'Vendedor', key: (it, o) => o[4], name: k => (D.dims.vendedores[k]) || (+k ? `Cód. ${k} (sem cadastro)` : 'Sem vendedor') },
        cliente:  { label: 'Cliente', key: (it, o) => o[5], name: k => nameOf('clientes', k, 'Cliente') },
        produto:  { label: 'Produto', key: it => it[1], name: k => prod(k)[0] },
        marca:    { label: 'Marca', key: it => prod(it[1])[1], name: k => nameOf('marcas', k, 'Sem marca') },
        grupo:    { label: 'Grupo', key: it => prod(it[1])[2], name: k => nameOf('grupos', k, 'Sem grupo') },
        loja:     { label: 'Loja', key: (it, o) => o[3], name: k => nameOf('lojas', k, 'Loja') },
        tipo:     { label: 'Tipo', key: (it, o) => o[2], name: k => TIPOS[k] || k },
        dia:      { label: 'Dia', time: true, key: (it, o) => o[1], name: k => dBR(k) },
        semana:   { label: 'Semana', time: true, key: (it, o) => weekKey(o[1]), name: k => 'sem. ' + dBR(k).slice(0, 5) },
        mes:      { label: 'Mês', time: true, key: (it, o) => o[1].slice(0, 7), name: k => MESES[+k.slice(5, 7) - 1] + '/' + k.slice(2, 4) },
        ano:      { label: 'Ano', time: true, key: (it, o) => o[1].slice(0, 4), name: k => k },
    };

    const MEASURES = {
        valor:   { label: 'Faturamento líquido', fmt: money, money: true },
        vendas:  { label: 'Vendas brutas', fmt: money, money: true },
        devol:   { label: 'Devoluções', fmt: money, money: true },
        qtd:     { label: 'Peças', fmt: qty },
        pedidos: { label: 'Pedidos', fmt: qty },
        clientes:{ label: 'Clientes', fmt: qty },
        ticket:  { label: 'Ticket médio', fmt: money, money: true },
        share:   { label: '% do total', fmt: pct, derived: true },
    };
    if (CFG.margin) {
        MEASURES.margem = { label: 'Margem estimada', fmt: money, money: true };
        MEASURES.margemPct = { label: 'Margem %', fmt: pct };
    }

    // Medidas que somam (a % do total faz sentido); ticket, clientes e margem % não.
    const ADDITIVE = new Set(['valor', 'vendas', 'devol', 'qtd', 'pedidos', 'margem']);

    const acc = () => ({ valor: 0, vendas: 0, devol: 0, qtd: 0, custo: 0, base: 0, ped: new Set(), cli: new Set() });
    function add(a, it, o) {
        const v = it[3];
        a.valor += v; a.qtd += it[2];
        if (o[2] === 'A') a.devol -= v; else { a.vendas += v; a.ped.add(it[0]); a.cli.add(o[5]); }
        if (it[4] != null) { a.custo += it[4]; a.base += v; }
    }
    function measure(a, m) {
        if (!a) return 0;
        switch (m) {
            case 'valor': return a.valor;
            case 'vendas': return a.vendas;
            case 'devol': return a.devol;
            case 'qtd': return a.qtd;
            case 'pedidos': return a.ped.size;
            case 'clientes': return a.cli.size;
            case 'ticket': return a.ped.size ? a.vendas / a.ped.size : 0;
            case 'margem': return a.base - a.custo;
            case 'margemPct': return a.base ? (a.base - a.custo) / a.base : null;
        }
        return 0;
    }

    /* ---------- filtros ---------- */
    const clienteKey = () => findKey('clientes', S.f.cliente);
    const produtoKey = () => findKey('produtos', S.f.produto);
    function findKey(dict, text) {
        if (!text || !D) return null;
        const t = text.trim().toLowerCase();
        const m = t.match(/^#?(\d+)\s+·/); // opção do datalist: "#123 · NOME"
        if (m) return +m[1];
        for (const [k, v] of Object.entries(D.dims[dict])) {
            const n = (Array.isArray(v) ? v[0] : v).toLowerCase();
            if (n === t) return +k;
        }
        return -1; // texto que não casa com ninguém → nada
    }

    function predicate(extra) {
        const f = S.f, ck = clienteKey(), pk = produtoKey();
        return (it, o) => {
            if (f.loja !== '' && o[3] != f.loja) return false;
            if (f.vendedor !== '' && o[4] != f.vendedor) return false;
            if (f.tipo === 'PV' ? o[2] === 'A' : (f.tipo && o[2] !== f.tipo)) return false;
            if (f.marca !== '' && prod(it[1])[1] != f.marca) return false;
            if (f.grupo !== '' && prod(it[1])[2] != f.grupo) return false;
            if (ck != null && o[5] !== ck) return false;
            if (pk != null && it[1] !== pk) return false;
            if (extra) for (const [dim, k] of extra) if (String(DIMS[dim].key(it, o)) !== String(k)) return false;
            return true;
        };
    }

    // Itens filtrados do período atual (cur) e do anterior (prev).
    function filtered(extra) {
        const ok = predicate(extra), cur = [], prev = [];
        const pf = D.period.from;
        for (const it of D.items) {
            const o = D.orders[it[0]];
            if (!ok(it, o)) continue;
            (o[1] >= pf ? cur : prev).push(it);
        }
        return { cur, prev };
    }

    function group(items, dim, dim2) {
        const map = new Map(), d1 = DIMS[dim], d2 = dim2 ? DIMS[dim2] : null;
        for (const it of items) {
            const o = D.orders[it[0]];
            const k = d1.key(it, o);
            let r = map.get(k);
            if (!r) { r = { key: k, tot: acc(), cols: d2 ? new Map() : null }; map.set(k, r); }
            add(r.tot, it, o);
            if (d2) {
                const k2 = d2.key(it, o);
                let c = r.cols.get(k2);
                if (!c) { c = acc(); r.cols.set(k2, c); }
                add(c, it, o);
            }
        }
        return map;
    }
    function total(items) { const a = acc(); for (const it of items) add(a, it, D.orders[it[0]]); return a; }

    /* ---------- carga ---------- */
    function presetRange(p) {
        const t = new Date(); const y = t.getFullYear(), m = t.getMonth();
        const back = n => { const d = new Date(t); d.setDate(d.getDate() - n); return d; };
        switch (p) {
            case 'hoje': return [t, t];
            case '7d': return [back(6), t];
            case '30d': return [back(29), t];
            case 'mes': return [new Date(y, m, 1), t];
            case 'mesant': return [new Date(y, m - 1, 1), new Date(y, m, 0)];
            case 'ano': return [new Date(y, 0, 1), t];
            case 'tudo': return [new Date(2025, 0, 1), t];
        }
        return null;
    }

    function setStatus(msg, err) { const el = $('#biStatus'); el.textContent = msg; el.classList.toggle('err', !!err); }

    async function load(fresh) {
        if (S.preset) { const r = presetRange(S.preset); S.from = iso(r[0]); S.to = iso(r[1]); }
        $('#biFrom').value = S.from; $('#biTo').value = S.to;
        $$('#biPresets button').forEach(b => b.classList.toggle('on', b.dataset.p === S.preset));
        persist();

        $('#bi').classList.add('bi-loading'); $('#biRefresh').disabled = true;
        setStatus('Lendo o ERP…');
        try {
            const q = new URLSearchParams({ from: S.from, to: S.to });
            if (fresh) q.set('fresh', '1');
            const res = await fetch(CFG.dataUrl + '?' + q, { headers: { Accept: 'application/json' } });
            const j = await res.json();
            if (!res.ok) throw new Error(j.message || ('Erro ' + res.status));
            D = j;
            fillFilterOptions();
            render();
            const g = new Date(D.generated_at);
            if (['vendas', 'produtos'].includes($('#bi').dataset.tab)) setStatus(`${dBR(D.period.from)} a ${dBR(D.period.to)} · comparando com ${dBR(D.prev.from)} a ${dBR(D.prev.to)} · dados do ERP de ${g.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}`);
        } catch (e) {
            setStatus('⚠ ' + e.message, true);
        } finally {
            $('#bi').classList.remove('bi-loading'); $('#biRefresh').disabled = false;
        }
    }

    function fillFilterOptions() {
        const opts = (sel, dict, val, all) => {
            const entries = Object.entries(dict).sort((a, b) => String(a[1]).localeCompare(String(b[1]), 'pt-BR'));
            sel.innerHTML = `<option value="">${all}</option>` + entries.map(([k, v]) => `<option value="${k}">${esc(v)}</option>`).join('');
            sel.value = val; if (sel.value !== String(val)) sel.value = '';
        };
        // Marcas/grupos: só os que aparecem nos produtos vendidos no período
        const usedM = new Set(), usedG = new Set();
        Object.values(D.dims.produtos).forEach(p => { usedM.add(String(p[1])); usedG.add(String(p[2])); });
        const only = (dict, used) => Object.fromEntries(Object.entries(dict).filter(([k]) => used.has(k)));
        opts($('#fLoja'), D.dims.lojas, S.f.loja, 'Todas');
        opts($('#fVendedor'), D.dims.vendedores, S.f.vendedor, 'Todos');
        opts($('#fMarca'), only(D.dims.marcas, usedM), S.f.marca, 'Todas');
        opts($('#fGrupo'), only(D.dims.grupos, usedG), S.f.grupo, 'Todos');
        $('#fTipo').value = S.f.tipo;
        $('#dlClientes').innerHTML = Object.entries(D.dims.clientes).map(([k, v]) => `<option value="#${k} · ${esc(v)}">`).join('');
        $('#dlProdutos').innerHTML = Object.entries(D.dims.produtos).filter(([k]) => k !== '0').map(([k, v]) => `<option value="#${k} · ${esc(v[0])}">`).join('');
        $('#fCliente').value = S.f.cliente; $('#fProduto').value = S.f.produto;
        markActive();
    }
    function markActive() {
        [['#fLoja', 'loja'], ['#fVendedor', 'vendedor'], ['#fMarca', 'marca'], ['#fGrupo', 'grupo'], ['#fTipo', 'tipo'], ['#fCliente', 'cliente'], ['#fProduto', 'produto']]
            .forEach(([s, k]) => $(s).classList.toggle('active', !!S.f[k]));
    }

    /* ---------- render ---------- */
    function render() {
        if (!D) return;
        const { cur, prev } = filtered();
        renderKpis(total(cur), total(prev));
        renderChart(cur, prev);
        renderRanks(cur);
        renderPivot(cur);
        document.dispatchEvent(new CustomEvent('bi:rendered'));
    }

    function delta(c, p, inverse, isPct) {
        if (p == null || c == null) return '';
        if (isPct) { // percentuais: diferença em pontos percentuais
            const d = (c - p) * 100;
            return `<b class="${d === 0 ? '' : (d > 0 ? 'up' : 'down')}">${d > 0 ? '▲' : (d < 0 ? '▼' : '')} ${nf1.format(Math.abs(d))} p.p.</b> vs anterior`;
        }
        if (!p) return c ? '<span>novo no período</span>' : '<span>—</span>';
        const r = (c - p) / Math.abs(p);
        const good = inverse ? r < 0 : r > 0;
        return `<b class="${r === 0 ? '' : (good ? 'up' : 'down')}">${r > 0 ? '▲' : (r < 0 ? '▼' : '')} ${nf1.format(Math.abs(r) * 100)}%</b> vs anterior`;
    }
    function renderKpis(a, b) {
        const cards = [
            ['Faturamento líquido', 'valor', moneyShort, true],
            ['Vendas brutas', 'vendas', moneyShort],
            ['Devoluções', 'devol', moneyShort, false, true],
            ['Pedidos', 'pedidos', qty],
            ['Ticket médio', 'ticket', moneyShort],
            ['Peças vendidas', 'qtd', qty],
            ['Clientes que compraram', 'clientes', qty],
        ];
        if (CFG.margin) {
            cards.push(['Margem estimada', 'margem', moneyShort]);
            cards.push(['Margem %', 'margemPct', pct]);
        }
        $('#biKpis').innerHTML = cards.map(([l, m, f, main, inv]) => {
            const c = measure(a, m), p = measure(b, m);
            return `<div class="bi-kpi${main ? ' main' : ''}" title="${esc(MEASURES[m] ? MEASURES[m].fmt(c) : c)}">
                <div class="l">${l}</div><div class="v">${f(c)}</div>
                <div class="d">${delta(c, p, inv, m === 'margemPct')}</div></div>`;
        }).join('');
    }

    function renderChart(cur, prev) {
        const days = Math.round((parse(D.period.to) - parse(D.period.from)) / 864e5) + 1;
        let g = S.gran === 'auto' ? (days <= 45 ? 'dia' : (days <= 200 ? 'semana' : 'mes')) : S.gran;
        $$('#biChartGran button').forEach(b => b.classList.toggle('on', b.dataset.g === S.gran));

        // Buckets do período atual em sequência contínua (dias sem venda = 0)
        const keys = [], step = parse(D.period.from), end = parse(D.period.to);
        const kf = DIMS[g].key;
        while (step <= end) {
            const k = kf(null, [0, iso(step)]);
            if (keys[keys.length - 1] !== k) keys.push(k);
            step.setDate(step.getDate() + 1);
        }
        const curMap = group(cur, g);
        // Período anterior: alinha por posição (1º bucket com 1º bucket)
        const pkeys = [], ps = parse(D.prev.from), pe = parse(D.prev.to);
        while (ps <= pe) { const k = kf(null, [0, iso(ps)]); if (pkeys[pkeys.length - 1] !== k) pkeys.push(k); ps.setDate(ps.getDate() + 1); }
        const prevMap = group(prev, g);

        const vals = keys.map(k => measure(curMap.get(k)?.tot, 'valor'));
        const pvals = keys.map((k, i) => pkeys[i] != null ? measure(prevMap.get(pkeys[i])?.tot, 'valor') : null);
        const peds = keys.map(k => measure(curMap.get(k)?.tot, 'pedidos'));
        $('#biChartSub').textContent = `por ${DIMS[g].label.toLowerCase()} · barras = faturamento líquido · linha tracejada = período anterior`;

        const data = {
            labels: keys.map(k => DIMS[g].name(k)),
            datasets: [
                { type: 'bar', label: 'Faturamento', data: vals, backgroundColor: '#2b7de0', borderRadius: 3, order: 2 },
                { type: 'line', label: 'Período anterior', data: pvals, borderColor: '#9aa6b2', borderDash: [5, 4], pointRadius: 0, borderWidth: 1.5, tension: .25, order: 1 },
            ],
        };
        const opts = {
            maintainAspectRatio: false, animation: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: {
                    label: c => `${c.dataset.label}: ${money(c.raw)}`,
                    afterBody: items => `Pedidos: ${peds[items[0].dataIndex]}`,
                } },
            },
            scales: {
                y: { ticks: { callback: v => moneyShort(v).replace('US$ ', '') }, grid: { color: '#eef1f5' } },
                x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true } },
            },
            onClick: (e, els) => { if (els.length) openDrill([[g, keys[els[0].index]]]); },
        };
        if (chart) { chart.data = data; chart.options = opts; chart.update(); }
        else chart = new Chart($('#biChart'), { data, options: opts });
    }

    function renderRanks(cur) {
        $$('.bi-ranks [data-rank]').forEach(card => {
            const dim = card.dataset.rank;
            const m = dim === 'produto' ? S.rankProduto : 'valor';
            $$('[data-rank-m] button', card).forEach(b => b.classList.toggle('on', b.dataset.m === m));
            const rows = [...group(cur, dim).values()].map(r => ({ key: r.key, v: measure(r.tot, m), a: r.tot }))
                .filter(r => r.v).sort((x, y) => y.v - x.v);
            const tot = rows.reduce((s, r) => s + r.v, 0);
            const max = rows.length ? Math.max(...rows.map(r => Math.abs(r.v))) : 1;
            const f = m === 'qtd' ? qty : moneyShort;
            const body = $('.bi-rank-body', card);
            if (!rows.length) { body.innerHTML = '<div class="bi-empty">Sem vendas com esses filtros.</div>'; return; }
            body.innerHTML = rows.slice(0, 10).map((r, i) => {
                const sub = m === 'qtd' ? moneyShort(r.a.valor) : (dim === 'produto' ? qty(r.a.qtd) + ' pç' : r.a.ped.size + ' ped.');
                return `<div class="bi-rk" data-k="${esc(r.key)}" title="${esc(DIMS[dim].name(r.key))}">
                    <span class="n">${i + 1}</span><span class="t">${esc(DIMS[dim].name(r.key))}</span>
                    <span class="v">${f(r.v)}<span class="s">${pct(tot ? r.v / tot : 0)}</span></span>
                    <span class="bar"><i style="width:${Math.max(2, Math.abs(r.v) / max * 100)}%"></i></span>
                    <span></span><span class="bi-muted" style="grid-column:2/4;font-size:10.5px">${sub}</span>
                </div>`;
            }).join('') + (rows.length > 10 ? `<div class="bi-hint">+ ${rows.length - 10} outros</div>` : '');
            $$('.bi-rk', body).forEach(el => el.onclick = () => openDrill([[dim, el.dataset.k]]));
        });
    }

    /* ---------- tabela dinâmica ---------- */
    function fillPivotSelects() {
        const dimOpts = Object.entries(DIMS).map(([k, d]) => `<option value="${k}">${d.label}</option>`).join('');
        $('#pRows').innerHTML = dimOpts;
        $('#pCols').innerHTML = '<option value="">(nenhuma)</option>' + dimOpts;
        $('#pMeasure').innerHTML = Object.entries(MEASURES).map(([k, m]) => `<option value="${k}">${m.label}</option>`).join('');
        if (!MEASURES[S.p.measure]) S.p.measure = 'valor';
        $('#pRows').value = S.p.rows; $('#pCols').value = S.p.cols; $('#pMeasure').value = S.p.measure; $('#pSearch').value = S.p.search;
    }

    function renderPivot(cur) {
        const P = S.p, rd = DIMS[P.rows], cd = P.cols && P.cols !== P.rows ? DIMS[P.cols] : null;
        const m = P.measure, M = MEASURES[m];
        const base = m === 'share' ? 'valor' : m;
        const map = group(cur, P.rows, cd ? P.cols : null);
        const grand = total(cur);
        const grandV = measure(grand, base);
        const val = a => m === 'share' ? (grandV ? measure(a, 'valor') / grandV : 0) : measure(a, base);

        // Colunas
        let colKeys = [], note = '';
        if (cd) {
            const ct = new Map();
            for (const r of map.values()) for (const [k, a] of r.cols) ct.set(k, (ct.get(k) || 0) + Math.abs(measure(a, base) || 0));
            colKeys = [...ct.keys()];
            if (cd.time) colKeys.sort();
            else colKeys.sort((a, b) => ct.get(b) - ct.get(a));
            if (colKeys.length > 60) { note = `Mostrando as 60 maiores de ${colKeys.length} colunas; o Total considera todas.`; colKeys = colKeys.slice(0, 60); }
        }
        const colTot = new Map();
        if (cd) for (const it of cur) {
            const o = D.orders[it[0]], k = cd.key(it, o);
            let a = colTot.get(k); if (!a) { a = acc(); colTot.set(k, a); } add(a, it, o);
        }

        // Linhas
        const q = P.search.trim().toLowerCase();
        let rows = [...map.values()].map(r => ({ key: r.key, name: rd.name(r.key), tot: r.tot, cols: r.cols, v: val(r.tot) }));
        if (q) rows = rows.filter(r => r.name.toLowerCase().includes(q));
        const dir = P.asc ? 1 : -1;
        if (P.sort === 'name') rows.sort((a, b) => dir * (rd.time ? String(a.key).localeCompare(String(b.key)) : a.name.localeCompare(b.name, 'pt-BR')));
        else if (P.sort.startsWith('c:')) { const ck = P.sort.slice(2); rows.sort((a, b) => dir * ((val(a.cols?.get(colKeys.find(k => String(k) === ck))) || 0) - (val(b.cols?.get(colKeys.find(k => String(k) === ck))) || 0))); }
        else rows.sort((a, b) => dir * ((a.v ?? -Infinity) - (b.v ?? -Infinity)));

        const fmt = v => (v == null ? '—' : M.fmt(v));
        const cls = v => (v == null || v === 0) ? 'zero' : (v < 0 ? 'neg' : '');
        const sortCls = k => P.sort === k ? `sorted${P.asc ? ' asc' : ''}` : '';

        let h = `<thead><tr><th data-s="name" class="${sortCls('name')}">${rd.label} (${rows.length})</th>`;
        for (const k of colKeys) h += `<th data-s="c:${esc(k)}" class="${sortCls('c:' + k)}">${esc(cd.name(k))}</th>`;
        h += `<th data-s="measure" class="${sortCls('measure')}">${cd ? 'Total' : M.label}</th>`;
        if (!cd && m !== 'share') h += `<th>% total</th>`;
        h += `</tr></thead><tbody>`;

        const MAX = 2000;
        for (const r of rows.slice(0, MAX)) {
            h += `<tr><td class="lbl" data-k="${esc(r.key)}" title="${esc(r.name)}">${esc(r.name)}</td>`;
            for (const k of colKeys) { const v = r.cols.has(k) ? val(r.cols.get(k)) : 0; h += `<td class="cell ${cls(v)}" data-k="${esc(r.key)}" data-c="${esc(k)}">${v ? fmt(v) : '·'}</td>`; }
            h += `<td class="${cd ? 'totc ' : ''}${cls(r.v)}">${fmt(r.v)}</td>`;
            if (!cd && m !== 'share') h += `<td class="bi-muted">${ADDITIVE.has(m) && grandV ? pct(r.v / grandV) : '—'}</td>`;
            h += `</tr>`;
        }
        h += `</tbody><tfoot><tr><td>Total</td>`;
        for (const k of colKeys) h += `<td>${fmt(val(colTot.get(k)))}</td>`;
        h += `<td>${fmt(val(grand))}</td>`;
        if (!cd && m !== 'share') h += `<td></td>`;
        h += `</tr></tfoot>`;

        if (rows.length > MAX) note += ` Mostrando ${MAX} de ${rows.length} linhas (use o filtro ou exporte).`;
        if (!rows.length) h = `<tbody><tr><td class="bi-empty">Sem dados com esses filtros.</td></tr></tbody>`;
        $('#pTable').innerHTML = h;
        $('#pNote').textContent = note.trim();

        pivotView = {
            title: `${M.label} por ${rd.label}${cd ? ' x ' + cd.label : ''}`,
            headers: [rd.label, ...colKeys.map(k => cd.name(k)), cd ? 'Total' : M.label],
            rows: rows.map(r => [r.name, ...colKeys.map(k => r.cols.has(k) ? round(val(r.cols.get(k))) : 0), round(r.v)])
                .concat([['TOTAL', ...colKeys.map(k => round(val(colTot.get(k)))), round(val(grand))]]),
            money: M.money ? Array.from({ length: colKeys.length + 1 }, (_, i) => i + 1) : [],
        };

        $$('#pTable thead th[data-s]').forEach(th => th.onclick = () => {
            const s = th.dataset.s;
            if (P.sort === s) P.asc = !P.asc; else { P.sort = s; P.asc = s === 'name'; }
            persist(); renderPivot(filtered().cur);
        });
        $$('#pTable td.lbl').forEach(td => td.onclick = () => openDrill([[P.rows, td.dataset.k]]));
        $$('#pTable td.cell').forEach(td => td.onclick = () => openDrill([[P.rows, td.dataset.k], [P.cols, td.dataset.c]]));
    }
    const round = v => (v == null || !isFinite(v)) ? null : Math.round(v * 100) / 100;

    /* ---------- detalhamento: pedidos → itens ---------- */
    let drillModal = null;
    function openDrill(extra) {
        const { cur } = filtered(extra || []);
        const byOrder = new Map();
        for (const it of cur) {
            let r = byOrder.get(it[0]);
            if (!r) { r = { idx: it[0], o: D.orders[it[0]], valor: 0, qtd: 0, items: [] }; byOrder.set(it[0], r); }
            r.valor += it[3]; r.qtd += it[2]; r.items.push(it);
        }
        const rows = [...byOrder.values()].sort((a, b) => b.o[1].localeCompare(a.o[1]) || b.o[0] - a.o[0]);
        const label = (extra || []).map(([d, k]) => `${DIMS[d].label}: ${DIMS[d].name(isNaN(k) || DIMS[d].time ? k : +k)}`).join(' · ');
        const tot = rows.reduce((s, r) => s + r.valor, 0);
        $('#dTitle').textContent = label || 'Todos os pedidos';
        $('#dSub').textContent = `${rows.length} pedido(s) · ${money(tot)} · ${dBR(D.period.from)} a ${dBR(D.period.to)}`;

        let h = `<thead><tr><th>Pedido</th><th>Data</th><th>Tipo</th><th style="text-align:left">Cliente</th><th style="text-align:left">Vendedor</th><th>Peças</th><th>Valor</th><th>Total do pedido</th></tr></thead><tbody>`;
        for (const r of rows) {
            const o = r.o;
            h += `<tr class="order" data-i="${r.idx}"><td><b>#${o[0]}</b> <span class="bi-muted">▸</span></td><td>${dBR(o[1])}</td>
                <td><span class="tag ${o[2]}">${TIPOS[o[2]]}</span></td>
                <td style="text-align:left">${esc(DIMS.cliente.name(o[5]))}</td><td style="text-align:left">${esc(DIMS.vendedor.name(o[4]))}</td>
                <td>${qty(r.qtd)}</td><td class="${r.valor < 0 ? 'neg' : ''}"><b>${money(r.valor)}</b></td><td class="bi-muted">${money(o[6])}</td></tr>`;
        }
        h += `</tbody><tfoot><tr><td colspan="5">Total</td><td>${qty(rows.reduce((s, r) => s + r.qtd, 0))}</td><td>${money(tot)}</td><td></td></tr></tfoot>`;
        $('#dTable').innerHTML = rows.length ? h : '<tbody><tr><td class="bi-empty">Nenhum pedido.</td></tr></tbody>';

        $$('#dTable tr.order').forEach(tr => tr.onclick = () => {
            const nx = tr.nextElementSibling;
            if (nx && nx.classList.contains('items')) { nx.remove(); tr.querySelector('.bi-muted').textContent = '▸'; return; }
            tr.querySelector('.bi-muted').textContent = '▾';
            const idx = +tr.dataset.i;
            const all = D.items.filter(it => it[0] === idx); // todos os itens do pedido, não só os do filtro
            const inner = all.map(it => `<tr><td style="padding-left:28px">${esc(prod(it[1])[0])}</td>
                <td class="bi-muted">${esc(DIMS.marca.name(prod(it[1])[1]))}</td>
                <td>${qty(it[2])} pç</td><td>${it[2] ? money(it[3] / it[2]) + ' un.' : ''}</td><td><b>${money(it[3])}</b></td>
                ${CFG.margin ? `<td class="bi-muted">${it[4] != null ? 'margem ' + money(it[3] - it[4]) : 'sem custo'}</td>` : ''}</tr>`).join('');
            const row = document.createElement('tr'); row.className = 'items';
            row.innerHTML = `<td colspan="8"><table class="bi-table">${inner}</table></td>`;
            tr.after(row);
        });

        drillRows = rows.flatMap(r => r.items.map(it => [r.o[0], dBR(r.o[1]), TIPOS[r.o[2]], DIMS.cliente.name(r.o[5]), DIMS.vendedor.name(r.o[4]),
            prod(it[1])[0], DIMS.marca.name(prod(it[1])[1]), it[2], round(it[3]), ...(CFG.margin ? [it[4] != null ? round(it[3] - it[4]) : null] : [])]));
        drillTitle = label || 'Pedidos';

        drillModal = drillModal || new bootstrap.Modal($('#biDrill'));
        drillModal.show();
    }
    let drillTitle = 'Pedidos';

    /* ---------- exportar ---------- */
    async function exportXlsx(payload) {
        try {
            const res = await fetch(CFG.exportUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CFG.csrf, Accept: 'application/octet-stream' },
                body: JSON.stringify(payload),
            });
            if (!res.ok) throw new Error('Erro ' + res.status);
            const blob = await res.blob();
            const cd = res.headers.get('Content-Disposition') || '';
            const name = (cd.match(/filename="?([^";]+)"?/) || [])[1] || 'bi.xlsx';
            const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = name; a.click();
            setTimeout(() => URL.revokeObjectURL(a.href), 2000);
        } catch (e) { setStatus('⚠ Falha ao exportar: ' + e.message, true); }
    }

    /* ---------- eventos ---------- */
    $$('#biPresets button').forEach(b => b.onclick = () => { S.preset = b.dataset.p; load(); });
    const onDate = () => {
        if (!$('#biFrom').value || !$('#biTo').value) return;
        S.preset = null; S.from = $('#biFrom').value; S.to = $('#biTo').value;
        if (S.from > S.to) [S.from, S.to] = [S.to, S.from];
        load();
    };
    $('#biFrom').onchange = onDate; $('#biTo').onchange = onDate;
    // O botão ↻ vale para a aba ativa: Vendas/Produtos releem os fatos de
    // venda; as outras abas escutam o mesmo evento (script-extras).
    $('#biRefresh').onclick = () => document.dispatchEvent(new CustomEvent('bi:refresh'));
    document.addEventListener('bi:refresh', () => { if (['vendas', 'produtos'].includes($('#bi').dataset.tab)) load(true); });

    [['#fLoja', 'loja'], ['#fVendedor', 'vendedor'], ['#fMarca', 'marca'], ['#fGrupo', 'grupo'], ['#fTipo', 'tipo']].forEach(([s, k]) =>
        $(s).onchange = e => { S.f[k] = e.target.value; persist(); markActive(); render(); });
    [['#fCliente', 'cliente'], ['#fProduto', 'produto']].forEach(([s, k]) => {
        const el = $(s);
        el.onchange = () => { S.f[k] = el.value.trim(); persist(); markActive(); render(); };
        el.onsearch = el.onchange;
        el.addEventListener('keyup', e => { if (e.key === 'Escape' || (el.value === '' && S.f[k])) { el.value = ''; el.onchange(); } });
    });
    $('#fLimpar').onclick = () => {
        S.f = { loja: '', vendedor: '', marca: '', grupo: '', tipo: '', cliente: '', produto: '' };
        persist(); fillFilterOptions(); render();
    };

    $$('#biChartGran button').forEach(b => b.onclick = () => { S.gran = b.dataset.g; persist(); render(); });
    $$('[data-rank-m] button').forEach(b => b.onclick = () => { S.rankProduto = b.dataset.m; persist(); renderRanks(filtered().cur); });
    $$('[data-open]').forEach(a => a.onclick = e => {
        e.preventDefault();
        S.p.rows = a.dataset.open; S.p.cols = ''; S.p.sort = 'measure'; S.p.asc = false;
        if (a.dataset.open === 'produto') S.p.measure = S.rankProduto;
        fillPivotSelects(); persist(); renderPivot(filtered().cur);
        $('#biPivotCard').scrollIntoView({ behavior: 'smooth', block: 'start' });
    });

    $('#pRows').onchange = e => { S.p.rows = e.target.value; S.p.sort = DIMS[S.p.rows].time ? 'name' : 'measure'; S.p.asc = !!DIMS[S.p.rows].time; persist(); render(); };
    $('#pCols').onchange = e => { S.p.cols = e.target.value; if (S.p.sort.startsWith('c:')) S.p.sort = 'measure'; persist(); render(); };
    $('#pMeasure').onchange = e => { S.p.measure = e.target.value; persist(); render(); };
    let st; $('#pSearch').oninput = e => { clearTimeout(st); st = setTimeout(() => { S.p.search = e.target.value; persist(); renderPivot(filtered().cur); }, 150); };
    $('#pPedidos').onclick = () => openDrill([]);
    $('#pExport').onclick = () => pivotView && exportXlsx(pivotView);
    $('#dExport').onclick = () => exportXlsx({
        title: drillTitle,
        headers: ['Pedido', 'Data', 'Tipo', 'Cliente', 'Vendedor', 'Produto', 'Marca', 'Peças', 'Valor', ...(CFG.margin ? ['Margem est.'] : [])],
        rows: drillRows,
        money: CFG.margin ? [8, 9] : [8],
    });

    // Utilitários para as outras abas (script-extras)
    window.BIU = {
        $, $$, esc, money, moneyShort, qty, pct, nf1, dBR, iso, parse, setStatus, exportXlsx, round,
        prod: k => D ? prod(k) : ['Produto ' + k, 0, 0],
        dims: () => D && D.dims,
        current: () => D ? filtered().cur : null,
        order: i => D.orders[i],
        // "ver compras": abre a aba Vendas filtrada no cliente, período todo
        showClient(cod, nome) {
            S.preset = 'tudo';
            S.f = { loja: '', vendedor: '', marca: '', grupo: '', tipo: '', cliente: `#${cod} · ${nome}`, produto: '' };
            persist();
            window.BI_TAB('vendas');
            load();
        },
    };

    fillPivotSelects();
    load();
})();
</script>
