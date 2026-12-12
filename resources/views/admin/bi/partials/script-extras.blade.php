<script>
/*
 * BI — abas da fase 2: Produtos (curva ABC + estoque parado), Clientes
 * sumidos e A receber. Usa os utilitários que o script da aba Vendas expõe
 * em window.BIU. Cada aba busca os seus dados na primeira vez que é aberta.
 */
(function () {
    const CFG = window.BI_CFG, U = window.BIU;
    const { $, $$, esc, money, moneyShort, qty, pct, nf1, dBR, iso, parse, setStatus, exportXlsx, round } = U;
    const LS = 'bi.extras.v1';
    const saved = (() => { try { return JSON.parse(localStorage.getItem(LS)) || {}; } catch (e) { return {}; } })();
    const X = Object.assign({
        tab: 'vendas',
        st: { dias: '30', loja: '', busca: '', sort: 'valor', asc: false },
        cl: { dias: '30', min: '2', vend: '', atraso: false, busca: '', sort: 'total', asc: false,
              msg: 'Olá {nome}, tudo bem? Aqui é {vendedor}. Faz {dias} dias que você não compra com a gente — chegaram novidades, quer que eu te mande a lista atualizada?' },
        rc: { modo: 'cliente', vend: '', vencidas: false, busca: '', sort: 'saldo', asc: false },
    }, saved);
    ['st', 'cl', 'rc'].forEach(k => X[k] = Object.assign({}, { st: {}, cl: {}, rc: {} }[k], X[k]));
    const persist = () => localStorage.setItem(LS, JSON.stringify(X));

    const today = iso(new Date());
    const daysSince = d => d ? Math.round((parse(today) - parse(d)) / 864e5) : null;
    const cache = {};

    async function fetchJson(key, url, fresh) {
        if (cache[key] && !fresh) return cache[key];
        setStatus('Lendo o ERP…');
        $('#bi').classList.add('bi-loading');
        try {
            const res = await fetch(url + (fresh ? '?fresh=1' : ''), { headers: { Accept: 'application/json' } });
            const j = await res.json();
            if (!res.ok) throw new Error(j.message || ('Erro ' + res.status));
            cache[key] = j;
            const g = new Date(j.generated_at);
            setStatus(`Dados do ERP de ${g.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}`);
            return j;
        } catch (e) {
            setStatus('⚠ ' + e.message, true);
            return null;
        } finally {
            $('#bi').classList.remove('bi-loading');
        }
    }

    /* ---------- abas ---------- */
    const TABS = $$('#biTabs button').map(b => b.dataset.tab);
    function setTab(t) {
        if (!TABS.includes(t)) t = 'vendas';
        X.tab = t; persist();
        $('#bi').dataset.tab = t;
        $$('#biTabs button').forEach(b => b.classList.toggle('on', b.dataset.tab === t));
        $$('[data-panel]').forEach(p => p.hidden = p.dataset.panel !== t);
        if (location.hash !== '#' + t) history.replaceState(null, '', '#' + t);
        if (t === 'produtos') { renderAbc(); loadEstoque(); }
        if (t === 'clientes') loadClientes();
        if (t === 'receber') loadReceber();
        if (t === 'vendas') window.dispatchEvent(new Event('resize')); // gráfico estava escondido
    }
    window.BI_TAB = setTab;
    $$('#biTabs button').forEach(b => b.onclick = () => setTab(b.dataset.tab));
    document.addEventListener('bi:refresh', () => {
        const t = $('#bi').dataset.tab;
        if (t === 'produtos') loadEstoque(true);
        if (t === 'clientes') loadClientes(true);
        if (t === 'receber') loadReceber(true);
    });
    document.addEventListener('bi:rendered', () => { if ($('#bi').dataset.tab === 'produtos') renderAbc(); });

    /* tabela ordenável genérica: cols = [{k, label, cls, fmt, txt}] */
    function table(el, cols, rows, st, onSort, foot) {
        const sorted = [...rows];
        const c = cols.find(c => c.k === st.sort) || cols[0];
        const dir = st.asc ? 1 : -1;
        sorted.sort((a, b) => {
            const x = c.v(a), y = c.v(b);
            if (x == null && y == null) return 0;
            if (x == null) return 1; if (y == null) return -1;
            return dir * (typeof x === 'string' ? x.localeCompare(y, 'pt-BR') : x - y);
        });
        let h = '<thead><tr>' + cols.map(c => `<th data-k="${c.k}" class="${c.k === st.sort ? 'sorted' + (st.asc ? ' asc' : '') : ''}" ${c.txt ? 'style="text-align:left"' : ''}>${c.label}</th>`).join('') + '</tr></thead><tbody>';
        for (const r of sorted) h += '<tr>' + cols.map(c => `<td class="${c.txt ? 'txt ' : ''}${c.cls ? c.cls(r) : ''}">${c.html ? c.html(r) : esc(c.fmt ? c.fmt(c.v(r)) : c.v(r))}</td>`).join('') + '</tr>';
        h += '</tbody>';
        if (foot) h += '<tfoot><tr>' + foot.map(f => `<td>${f ?? ''}</td>`).join('') + '</tr></tfoot>';
        el.innerHTML = rows.length ? h : '<tbody><tr><td class="bi-empty">Nada com esses filtros.</td></tr></tbody>';
        $$('thead th', el).forEach(th => th.onclick = () => {
            const k = th.dataset.k;
            if (st.sort === k) st.asc = !st.asc; else { st.sort = k; st.asc = !!(cols.find(c => c.k === k).txt); }
            persist(); onSort();
        });
        return sorted;
    }
    const chip = (l, v) => `<span class="bi-chip">${l} <b>${v}</b></span>`;
    const fill = (sel, dict, val, all) => {
        sel.innerHTML = `<option value="">${all}</option>` + Object.entries(dict || {})
            .sort((a, b) => String(a[1]).localeCompare(String(b[1]), 'pt-BR'))
            .map(([k, v]) => `<option value="${k}">${esc(v)}</option>`).join('');
        sel.value = val; if (sel.value !== String(val)) sel.value = '';
    };

    /* ================= Produtos: curva ABC ================= */
    let abcRows = [];
    function renderAbc() {
        const cur = U.current();
        if (!cur) return;
        const map = new Map();
        for (const it of cur) {
            if (U.order(it[0])[2] === 'A' || !it[1]) continue; // só vendas com produto
            let r = map.get(it[1]);
            if (!r) { r = { cod: it[1], valor: 0, qtd: 0 }; map.set(it[1], r); }
            r.valor += it[3]; r.qtd += it[2];
        }
        const rows = [...map.values()].filter(r => r.valor > 0).sort((a, b) => b.valor - a.valor);
        const tot = rows.reduce((s, r) => s + r.valor, 0);
        let acc = 0;
        const dims = U.dims();
        rows.forEach((r, i) => {
            r.rank = i + 1; r.share = r.valor / tot;
            const before = acc; acc += r.share; r.acc = acc;
            r.cls = before < 0.8 ? 'A' : (before < 0.95 ? 'B' : 'C');
            const p = U.prod(r.cod); r.nome = p[0]; r.marca = dims.marcas[p[1]] || '—';
        });
        abcRows = rows;
        const sum = c => rows.filter(r => r.cls === c);
        $('#abcChips').innerHTML = ['A', 'B', 'C'].map(c => {
            const g = sum(c), v = g.reduce((s, r) => s + r.valor, 0);
            return `<span class="bi-chip"><span class="bi-cls ${c}">${c}</span> <b>${g.length}</b> produto(s) · ${moneyShort(v)} · ${pct(tot ? v / tot : 0)} do faturamento</span>`;
        }).join('');
        let h = '<thead><tr><th>#</th><th style="text-align:left">Produto</th><th style="text-align:left">Marca</th><th>Peças</th><th>Faturamento</th><th>% fat.</th><th>% acumulado</th><th>Classe</th></tr></thead><tbody>';
        for (const r of rows) h += `<tr><td class="bi-muted">${r.rank}</td><td class="txt"><b>${esc(r.nome)}</b></td><td class="txt bi-muted">${esc(r.marca)}</td>
            <td>${qty(r.qtd)}</td><td>${money(r.valor)}</td><td>${pct(r.share)}</td><td>${pct(r.acc)}</td><td style="text-align:center"><span class="bi-cls ${r.cls}">${r.cls}</span></td></tr>`;
        $('#abcTable').innerHTML = rows.length ? h + '</tbody>' : '<tbody><tr><td class="bi-empty">Sem vendas no período.</td></tr></tbody>';
    }
    $('#abcExport').onclick = () => exportXlsx({
        title: 'Curva ABC',
        headers: ['#', 'Produto', 'Marca', 'Peças', 'Faturamento', '% faturamento', '% acumulado', 'Classe'],
        rows: abcRows.map(r => [r.rank, r.nome, r.marca, r.qtd, round(r.valor), round(r.share * 100), round(r.acc * 100), r.cls]),
        money: [4],
    });

    /* ================= Produtos: estoque parado ================= */
    let ST = null, stView = [];
    async function loadEstoque(fresh) {
        const j = await fetchJson('estoque', CFG.estoqueUrl, fresh);
        if (!j) return;
        ST = j;
        fill($('#stLoja'), ST.lojas, X.st.loja, 'Todas as lojas');
        $('#stDias').value = X.st.dias; $('#stBusca').value = X.st.busca;
        renderEstoque();
    }
    function renderEstoque() {
        if (!ST) return;
        const min = +X.st.dias, loja = X.st.loja, q = X.st.busca.trim().toLowerCase();
        let rows = ST.rows.map(r => {
            const est = loja ? (r[5][loja] || 0) : r[4];
            const dias = daysSince(r[7]);
            const ritmo = r[9] / 90; // peças/dia nos últimos 90 dias
            return {
                cod: r[0], nome: r[1], marca: ST.marcas[r[2]] || '—', est, lojas: r[5], custo: r[6],
                ult: r[7], dias, q30: r[8], q90: r[9], ultCompra: r[10],
                cob: ritmo > 0 ? est / ritmo : null,
                valor: r[6] != null ? est * r[6] : null,
            };
        }).filter(r => r.est > 0)
          .filter(r => !min || r.dias == null || r.dias >= min)
          .filter(r => !q || r.nome.toLowerCase().includes(q) || r.marca.toLowerCase().includes(q));

        const totV = rows.reduce((s, r) => s + (r.valor || 0), 0);
        $('#stChips').innerHTML = chip('Produtos', rows.length) + chip('Peças paradas', qty(rows.reduce((s, r) => s + r.est, 0)))
            + (CFG.margin ? chip('Valor parado (custo médio)', moneyShort(totV)) : '')
            + chip('Nunca vendidos', rows.filter(r => !r.ult).length);

        const lojaTip = r => Object.entries(r.lojas).map(([l, n]) => `${ST.lojas[l] || 'Loja ' + l}: ${qty(n)}`).join(' · ');
        const cols = [
            { k: 'nome', label: 'Produto', txt: 1, v: r => r.nome, html: r => `<b>${esc(r.nome)}</b>` },
            { k: 'marca', label: 'Marca', txt: 1, v: r => r.marca, cls: () => 'bi-muted' },
            { k: 'est', label: 'Estoque', v: r => r.est, html: r => `<span title="${esc(lojaTip(r))}">${qty(r.est)}</span>` },
            { k: 'dias', label: 'Última venda', v: r => r.dias ?? 99999, cls: r => r.dias == null || r.dias >= 60 ? 'late' : (r.dias >= 30 ? 'warn' : ''),
              html: r => r.ult ? `${dBR(r.ult)} <span class="bi-muted">(${r.dias} d)</span>` : 'nunca vendeu' },
            { k: 'q30', label: 'Vendido 30d', v: r => r.q30, fmt: qty },
            { k: 'q90', label: 'Vendido 90d', v: r => r.q90, fmt: qty },
            { k: 'cob', label: 'Cobertura', v: r => r.cob ?? 99999, cls: r => r.cob == null || r.cob > 90 ? 'late' : '',
              html: r => r.cob == null ? 'sem giro' : `${qty(r.cob)} dias` },
            { k: 'ultCompra', label: 'Última compra', v: r => r.ultCompra || '', html: r => r.ultCompra ? dBR(r.ultCompra) : '—' },
        ];
        if (CFG.margin) {
            cols.push({ k: 'custo', label: 'Custo médio', v: r => r.custo, fmt: money });
            cols.push({ k: 'valor', label: 'Valor parado', v: r => r.valor, html: r => `<b>${money(r.valor)}</b>` });
        }
        if (!cols.find(c => c.k === X.st.sort)) X.st.sort = 'dias';
        stView = table($('#stTable'), cols, rows, X.st, renderEstoque);
    }
    $('#stDias').onchange = e => { X.st.dias = e.target.value; persist(); renderEstoque(); };
    $('#stLoja').onchange = e => { X.st.loja = e.target.value; persist(); renderEstoque(); };
    $('#stBusca').oninput = e => { X.st.busca = e.target.value; persist(); renderEstoque(); };
    $('#stExport').onclick = () => exportXlsx({
        title: 'Estoque parado',
        headers: ['Produto', 'Marca', 'Estoque', 'Última venda', 'Dias sem vender', 'Vendido 30d', 'Vendido 90d', 'Cobertura (dias)', 'Última compra', ...(CFG.margin ? ['Custo médio', 'Valor parado'] : [])],
        rows: stView.map(r => [r.nome, r.marca, r.est, r.ult ? dBR(r.ult) : 'nunca', r.dias, r.q30, r.q90, r.cob == null ? null : Math.round(r.cob),
            r.ultCompra ? dBR(r.ultCompra) : null, ...(CFG.margin ? [round(r.custo), round(r.valor)] : [])]),
        money: CFG.margin ? [9, 10] : [],
    });

    /* ================= Clientes sumidos ================= */
    let CL = null, clView = [];
    const phones = {}; // cod → telefone (compartilhado com A receber)

    async function loadClientes(fresh) {
        const j = await fetchJson('clientes', CFG.clientesUrl, fresh);
        if (!j) return;
        CL = j; Object.assign(phones, j.phones || {});
        fill($('#clVend'), CL.vendedores, X.cl.vend, 'Todos');
        $('#clDias').value = X.cl.dias; $('#clMin').value = X.cl.min; $('#clAtraso').checked = !!X.cl.atraso;
        $('#clBusca').value = X.cl.busca; $('#clMsg').value = X.cl.msg;
        renderClientes();
    }

    const digits = p => String(p || '').replace(/\D/g, '');
    function waLink(cod, nome, dias, vend) {
        const p = digits(phones[cod]);
        if (!p) return null;
        const primeiro = nome.split(/\s+/)[0];
        const nomeFmt = primeiro.charAt(0) + primeiro.slice(1).toLowerCase();
        const msg = X.cl.msg.replaceAll('{nome}', nomeFmt).replaceAll('{dias}', dias ?? '').replaceAll('{vendedor}', vend || '');
        return `https://wa.me/${p}?text=${encodeURIComponent(msg)}`;
    }
    const phoneCell = (cod, nome, dias, vend) => {
        const link = waLink(cod, nome, dias, vend);
        return `<div class="bi-phone"><input class="bi-in${phones[cod] ? ' ok' : ''}" data-cod="${cod}" value="${esc(phones[cod] || '')}" placeholder="+595 9xx xxx xxx" inputmode="tel">
            <a class="bi-wa${link ? '' : ' off'}" data-cod="${cod}" href="${link ? esc(link) : '#'}" target="_blank" rel="noopener" title="Abrir conversa no WhatsApp">💬</a></div>`;
    };
    function bindPhones(root, rerender) {
        $$('.bi-phone input', root).forEach(inp => {
            inp.onchange = async () => {
                const cod = inp.dataset.cod;
                inp.classList.remove('ok', 'err');
                try {
                    const res = await fetch(CFG.telefoneUrl.replace('__COD__', cod), {
                        method: 'PATCH',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': CFG.csrf },
                        body: JSON.stringify({ phone: inp.value }),
                    });
                    const j = await res.json();
                    if (!res.ok) throw new Error(j.message || 'Telefone inválido');
                    if (j.phone) phones[cod] = j.phone; else delete phones[cod];
                    inp.value = j.phone || '';
                    inp.classList.toggle('ok', !!j.phone);
                    setStatus(j.phone ? `Telefone salvo: ${j.phone}` : 'Telefone apagado');
                    rerender();
                } catch (e) {
                    inp.classList.add('err'); setStatus('⚠ ' + e.message, true);
                }
            };
            inp.onkeydown = e => { if (e.key === 'Enter') inp.blur(); };
        });
    }

    function renderClientes() {
        if (!CL) return;
        const min = +X.cl.dias, minPed = +X.cl.min, q = X.cl.busca.trim().toLowerCase();
        let rows = CL.rows.map(r => {
            const dias = daysSince(r[3]);
            const span = Math.round((parse(r[3]) - parse(r[2])) / 864e5);
            const intervalo = r[4] > 1 ? span / (r[4] - 1) : null; // compra a cada ~X dias
            return {
                cod: r[0], nome: r[1], primeira: r[2], ult: r[3], ped: r[4], total: r[5],
                vend: CL.vendedores[r[6]] || '—', vendCod: r[6], saldo: r[7], dias, intervalo,
                ticket: r[4] ? r[5] / r[4] : 0,
                atraso: intervalo ? dias / Math.max(intervalo, 1) : null,
            };
        }).filter(r => r.dias >= min && r.ped >= minPed)
          .filter(r => !X.cl.vend || String(r.vendCod) === String(X.cl.vend))
          .filter(r => !X.cl.atraso || (r.atraso != null && r.atraso >= 2))
          .filter(r => !q || r.nome.toLowerCase().includes(q));

        const totHist = rows.reduce((s, r) => s + r.total, 0);
        $('#clChips').innerHTML = chip('Clientes', rows.length)
            + chip('Já compraram', moneyShort(totHist))
            + chip('Ticket médio deles', moneyShort(rows.length ? totHist / rows.reduce((s, r) => s + r.ped, 0) : 0))
            + chip('Com WhatsApp', rows.filter(r => phones[r.cod]).length);

        const cols = [
            { k: 'nome', label: 'Cliente', txt: 1, v: r => r.nome,
              html: r => `<a href="#" class="bi-link" style="margin:0" data-show="${r.cod}" title="Ver as compras deste cliente">${esc(r.nome)}</a>` },
            { k: 'vend', label: 'Vendedor', txt: 1, v: r => r.vend, cls: () => 'bi-muted' },
            { k: 'dias', label: 'Sem comprar', v: r => r.dias, cls: r => r.dias >= 60 ? 'late' : (r.dias >= 30 ? 'warn' : ''),
              html: r => `${r.dias} dias <span class="bi-muted">(${dBR(r.ult)})</span>` },
            { k: 'intervalo', label: 'Costume', v: r => r.intervalo, html: r => r.intervalo == null ? '<span class="bi-muted">1 compra</span>' : `a cada ~${qty(r.intervalo)} d` },
            { k: 'atraso', label: 'Atraso', v: r => r.atraso, cls: r => r.atraso >= 3 ? 'late' : (r.atraso >= 2 ? 'warn' : ''),
              html: r => r.atraso == null ? '—' : `${nf1.format(r.atraso)}×` },
            { k: 'ped', label: 'Pedidos', v: r => r.ped, fmt: qty },
            { k: 'total', label: 'Total comprado', v: r => r.total, fmt: money },
            { k: 'ticket', label: 'Ticket', v: r => r.ticket, fmt: money },
        ];
        if (CFG.finance) cols.push({ k: 'saldo', label: 'Deve', v: r => r.saldo, cls: r => r.saldo > 0 ? 'late' : 'zero', html: r => r.saldo > 0 ? money(r.saldo) : '·' });
        cols.push({ k: 'wa', label: 'WhatsApp', v: r => phones[r.cod] ? 1 : 0, html: r => phoneCell(r.cod, r.nome, r.dias, r.vend) });

        clView = table($('#clTable'), cols, rows, X.cl, renderClientes);
        bindPhones($('#clTable'), renderClientes);
        $$('#clTable [data-show]').forEach(a => a.onclick = e => {
            e.preventDefault();
            const r = CL.rows.find(x => String(x[0]) === a.dataset.show);
            U.showClient(r[0], r[1]);
        });
    }
    $('#clDias').onchange = e => { X.cl.dias = e.target.value; persist(); renderClientes(); };
    $('#clMin').onchange = e => { X.cl.min = e.target.value; persist(); renderClientes(); };
    $('#clVend').onchange = e => { X.cl.vend = e.target.value; persist(); renderClientes(); };
    $('#clAtraso').onchange = e => { X.cl.atraso = e.target.checked; persist(); renderClientes(); };
    $('#clBusca').oninput = e => { X.cl.busca = e.target.value; persist(); renderClientes(); };
    $('#clMsg').onchange = e => { X.cl.msg = e.target.value; persist(); renderClientes(); };
    $('#clExport').onclick = () => exportXlsx({
        title: 'Clientes sumidos',
        headers: ['Cliente', 'Vendedor', 'Última compra', 'Dias sem comprar', 'Compra a cada (dias)', 'Atraso (x)', 'Pedidos', 'Total comprado', 'Ticket', ...(CFG.finance ? ['Deve'] : []), 'WhatsApp'],
        rows: clView.map(r => [r.nome, r.vend, dBR(r.ult), r.dias, r.intervalo == null ? null : Math.round(r.intervalo), r.atraso == null ? null : round(r.atraso),
            r.ped, round(r.total), round(r.ticket), ...(CFG.finance ? [round(r.saldo)] : []), phones[r.cod] || '']),
        money: CFG.finance ? [7, 8, 9] : [7, 8],
    });

    /* ================= A receber ================= */
    let RC = null, rcView = [];
    async function loadReceber(fresh) {
        if (!CFG.receberUrl) return;
        const j = await fetchJson('receber', CFG.receberUrl, fresh);
        if (!j) return;
        RC = j; Object.assign(phones, j.phones || {});
        fill($('#rcVend'), RC.vendedores, X.rc.vend, 'Todos');
        $('#rcVencidas').checked = !!X.rc.vencidas; $('#rcBusca').value = X.rc.busca;
        renderReceber();
    }
    function renderReceber() {
        if (!RC) return;
        $$('#rcModo button').forEach(b => b.classList.toggle('on', b.dataset.m === X.rc.modo));
        const q = X.rc.busca.trim().toLowerCase();
        const all = RC.rows.map(r => ({
            num: r[0], cod: r[1], nota: r[2], emis: r[3], venc: r[4], valor: r[5], saldo: r[6],
            cliente: RC.clientes[r[1]] || 'Cliente ' + r[1], vend: RC.vendedores[r[7]] || '—', vendCod: r[7],
            atraso: daysSince(r[4]),
        })).filter(r => !X.rc.vend || String(r.vendCod) === String(X.rc.vend))
           .filter(r => !q || r.cliente.toLowerCase().includes(q));

        // Cartões (respeitam vendedor/busca, não o "só vencidas")
        const sum = f => all.filter(f).reduce((s, r) => s + r.saldo, 0);
        const venc = r => r.atraso > 0;
        const k = [
            ['Em aberto', sum(() => true), ''],
            ['Vencido', sum(venc), 'red'],
            ['A vencer', sum(r => !venc(r)), ''],
            ['Atraso 1–30 dias', sum(r => r.atraso >= 1 && r.atraso <= 30), ''],
            ['31–60 dias', sum(r => r.atraso > 30 && r.atraso <= 60), ''],
            ['61–90 dias', sum(r => r.atraso > 60 && r.atraso <= 90), ''],
            ['Mais de 90 dias', sum(r => r.atraso > 90), 'red'],
        ];
        $('#rcKpis').innerHTML = k.map(([l, v, c]) => `<div class="bi-kpi ${c}"><div class="l">${l}</div><div class="v">${moneyShort(v)}</div></div>`).join('');

        const rows = X.rc.vencidas ? all.filter(venc) : all;
        const atrasoCls = d => d > 60 ? 'late' : (d > 0 ? 'warn' : '');
        const atrasoTxt = d => d > 0 ? `${d} dias` : (d === 0 ? 'vence hoje' : `vence em ${-d} d`);
        const cobrar = (cod, nome, dias) => {
            const p = digits(phones[cod]);
            if (!p) return '';
            const msg = `Olá ${nome.split(/\s+/)[0]}, tudo bem? Passando para lembrar do saldo em aberto conosco${dias > 0 ? ` (vencido há ${dias} dias)` : ''}. Consegue me confirmar a previsão de pagamento?`;
            return `<a class="bi-wa" href="https://wa.me/${p}?text=${encodeURIComponent(msg)}" target="_blank" rel="noopener" title="Cobrar pelo WhatsApp">💬</a>`;
        };

        if (X.rc.modo === 'cliente') {
            const g = new Map();
            for (const r of rows) {
                let c = g.get(r.cod);
                if (!c) { c = { cod: r.cod, cliente: r.cliente, vend: r.vend, n: 0, saldo: 0, vencido: 0, atraso: -99999 }; g.set(r.cod, c); }
                c.n++; c.saldo += r.saldo; if (venc(r)) c.vencido += r.saldo; c.atraso = Math.max(c.atraso, r.atraso);
            }
            const cr = [...g.values()];
            if (!['cliente', 'vend', 'n', 'saldo', 'vencido', 'atraso'].includes(X.rc.sort)) X.rc.sort = 'saldo';
            rcView = table($('#rcTable'), [
                { k: 'cliente', label: 'Cliente', txt: 1, v: r => r.cliente,
                  html: r => `<a href="#" class="bi-link" style="margin:0" data-cli="${esc(r.cliente)}" title="Ver as duplicatas">${esc(r.cliente)}</a>` },
                { k: 'vend', label: 'Vendedor', txt: 1, v: r => r.vend, cls: () => 'bi-muted' },
                { k: 'n', label: 'Duplicatas', v: r => r.n, fmt: qty },
                { k: 'atraso', label: 'Mais atrasada', v: r => r.atraso, cls: r => atrasoCls(r.atraso), html: r => atrasoTxt(r.atraso) },
                { k: 'vencido', label: 'Vencido', v: r => r.vencido, cls: r => r.vencido > 0 ? 'late' : 'zero', html: r => r.vencido > 0 ? money(r.vencido) : '·' },
                { k: 'saldo', label: 'Em aberto', v: r => r.saldo, html: r => `<b>${money(r.saldo)}</b> ${cobrar(r.cod, r.cliente, r.atraso)}` },
            ], cr, X.rc, renderReceber, ['Total', '', qty(rows.length), '', money(cr.reduce((s, r) => s + r.vencido, 0)), money(cr.reduce((s, r) => s + r.saldo, 0))]);
            $$('#rcTable [data-cli]').forEach(a => a.onclick = e => {
                e.preventDefault(); X.rc.modo = 'dup'; X.rc.busca = a.dataset.cli; $('#rcBusca').value = a.dataset.cli; X.rc.sort = 'venc'; X.rc.asc = true; persist(); renderReceber();
            });
        } else {
            if (!['num', 'cliente', 'vend', 'emis', 'venc', 'atraso', 'valor', 'saldo'].includes(X.rc.sort)) X.rc.sort = 'atraso';
            rcView = table($('#rcTable'), [
                { k: 'num', label: 'Duplicata', txt: 1, v: r => r.nota, html: r => `<b>${esc(r.num)}</b>` },
                { k: 'cliente', label: 'Cliente', txt: 1, v: r => r.cliente },
                { k: 'vend', label: 'Vendedor', txt: 1, v: r => r.vend, cls: () => 'bi-muted' },
                { k: 'emis', label: 'Emissão', v: r => r.emis, fmt: dBR },
                { k: 'venc', label: 'Vencimento', v: r => r.venc, fmt: dBR },
                { k: 'atraso', label: 'Atraso', v: r => r.atraso, cls: r => atrasoCls(r.atraso), html: r => atrasoTxt(r.atraso) },
                { k: 'valor', label: 'Valor', v: r => r.valor, fmt: money },
                { k: 'saldo', label: 'Saldo', v: r => r.saldo, html: r => `<b>${money(r.saldo)}</b> ${cobrar(r.cod, r.cliente, r.atraso)}` },
            ], rows, X.rc, renderReceber, ['Total', '', '', '', '', '', money(rows.reduce((s, r) => s + r.valor, 0)), money(rows.reduce((s, r) => s + r.saldo, 0))]);
        }
    }
    $$('#rcModo button').forEach(b => b.onclick = () => { X.rc.modo = b.dataset.m; persist(); renderReceber(); });
    if (CFG.finance) {
        $('#rcVend').onchange = e => { X.rc.vend = e.target.value; persist(); renderReceber(); };
        $('#rcVencidas').onchange = e => { X.rc.vencidas = e.target.checked; persist(); renderReceber(); };
        $('#rcBusca').oninput = e => { X.rc.busca = e.target.value; persist(); renderReceber(); };
        $('#rcExport').onclick = () => {
            const porCliente = X.rc.modo === 'cliente';
            exportXlsx(porCliente ? {
                title: 'A receber por cliente',
                headers: ['Cliente', 'Vendedor', 'Duplicatas', 'Dias da mais atrasada', 'Vencido', 'Em aberto', 'WhatsApp'],
                rows: rcView.map(r => [r.cliente, r.vend, r.n, r.atraso, round(r.vencido), round(r.saldo), phones[r.cod] || '']),
                money: [4, 5],
            } : {
                title: 'Duplicatas em aberto',
                headers: ['Duplicata', 'Cliente', 'Vendedor', 'Emissão', 'Vencimento', 'Dias de atraso', 'Valor', 'Saldo'],
                rows: rcView.map(r => [r.num, r.cliente, r.vend, dBR(r.emis), dBR(r.venc), r.atraso, round(r.valor), round(r.saldo)]),
                money: [6, 7],
            });
        };
    }

    setTab((location.hash || '').slice(1) || X.tab);
})();
</script>
