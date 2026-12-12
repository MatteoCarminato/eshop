{{-- "Perguntar ao BI": botão flutuante + painel lateral de chat (IA sobre os dados do ERP). --}}
<style>
.bic{--c-accent:#1257a8;--c-accent-w:#eaf2fc;--c-line:#e0e5ec;--c-ink:#0f141a;--c-ink2:#39434e;--c-muted:#737e8a;--c-panel2:#f7f9fb;font-size:13px;color:var(--c-ink)}
.bic *{box-sizing:border-box}
.bic-fab{position:fixed;right:22px;bottom:22px;z-index:1040;border:0;border-radius:24px;padding:11px 18px;background:var(--c-accent);color:#fff;font-weight:600;font-size:13px;box-shadow:0 6px 18px rgba(18,87,168,.35);cursor:pointer}
.bic-fab:hover{filter:brightness(1.08)}
.bic-panel{position:fixed;top:0;right:0;bottom:0;width:min(560px,100vw);z-index:1050;background:#fff;border-left:1px solid var(--c-line);box-shadow:-10px 0 30px rgba(14,22,34,.12);display:flex;flex-direction:column;transform:translateX(105%);transition:transform .2s ease}
.bic.open .bic-panel{transform:none}
.bic.open .bic-fab{display:none}
.bic-head{display:flex;align-items:center;gap:8px;padding:12px 14px;border-bottom:1px solid var(--c-line)}
.bic-head h5{margin:0;font-size:15px;font-weight:700}
.bic-head small{color:var(--c-muted)}
.bic-x{margin-left:auto;border:1px solid var(--c-line);background:#fff;border-radius:6px;padding:3px 9px;cursor:pointer;color:var(--c-ink2)}
.bic-x:hover{background:var(--c-accent-w)}
.bic-log{flex:1;overflow:auto;padding:14px;display:flex;flex-direction:column;gap:12px;background:var(--c-panel2)}
.bic-msg{max-width:100%;padding:10px 12px;border-radius:10px;line-height:1.5;overflow-x:auto}
.bic-msg.user{align-self:flex-end;max-width:85%;background:var(--c-accent);color:#fff;white-space:pre-wrap}
.bic-msg.bot{align-self:stretch;background:#fff;border:1px solid var(--c-line)}
.bic-msg.err{background:#fdedee;color:#a11f26;border:1px solid #f3c7ca}
.bic-msg.bot h1,.bic-msg.bot h2,.bic-msg.bot h3,.bic-msg.bot h4{font-size:13.5px;font-weight:700;margin:10px 0 4px}
.bic-msg.bot h1:first-child,.bic-msg.bot h2:first-child,.bic-msg.bot h3:first-child{margin-top:0}
.bic-msg.bot p{margin:0 0 6px}
.bic-msg.bot ul,.bic-msg.bot ol{margin:0 0 6px;padding-left:20px}
.bic-msg.bot table{border-collapse:collapse;margin:6px 0;font-size:12px;font-variant-numeric:tabular-nums}
.bic-msg.bot th,.bic-msg.bot td{border:1px solid var(--c-line);padding:3px 7px;text-align:left}
.bic-msg.bot th{background:var(--c-accent-w)}
.bic-msg.bot code{background:var(--c-panel2);padding:0 3px;border-radius:3px}
.bic-typing{color:var(--c-muted);font-style:italic}
.bic-sugs{display:flex;flex-wrap:wrap;gap:6px}
.bic-sugs button{border:1px solid var(--c-line);background:#fff;border-radius:14px;padding:5px 10px;font-size:12px;color:var(--c-ink2);cursor:pointer;text-align:left}
.bic-sugs button:hover{background:var(--c-accent-w);border-color:#c9ddf6}
.bic-form{display:flex;gap:8px;padding:10px 12px;border-top:1px solid var(--c-line);background:#fff}
.bic-form textarea{flex:1;resize:none;border:1px solid var(--c-line);border-radius:8px;padding:8px 10px;font-size:13px;font-family:inherit;min-height:42px;max-height:160px}
.bic-form textarea:focus{outline:0;border-color:#2b7de0;box-shadow:0 0 0 3px rgba(18,87,168,.14)}
.bic-form button{border:0;border-radius:8px;background:var(--c-accent);color:#fff;font-weight:600;padding:0 16px;cursor:pointer}
.bic-form button:disabled{opacity:.5;cursor:default}
.bic-foot{padding:0 12px 8px;color:var(--c-muted);font-size:11px;background:#fff}
</style>

<div class="bic" id="bic">
    <button type="button" class="bic-fab" id="bicOpen">💬 Perguntar ao BI</button>
    <aside class="bic-panel" aria-label="Perguntar ao BI">
        <div class="bic-head">
            <div>
                <h5>💬 Perguntar ao BI</h5>
                <small>Projeções, metas e sugestões com base nos últimos 24 meses do ERP</small>
            </div>
            <button type="button" class="bic-x" id="bicClear" title="Começar conversa nova">Limpar</button>
            <button type="button" class="bic-x" id="bicClose" style="margin-left:0" aria-label="Fechar">✕</button>
        </div>
        <div class="bic-log" id="bicLog"></div>
        <form class="bic-form" id="bicForm">
            <textarea id="bicInput" rows="1" placeholder="Ex.: se eu quiser faturar 1M mês que vem, qual o melhor caminho?" maxlength="2000"></textarea>
            <button type="submit" id="bicSend">Enviar</button>
        </form>
        <div class="bic-foot">Respostas da IA a partir de um resumo dos dados — confira os números antes de decidir. Enter envia, Shift+Enter quebra linha.</div>
    </aside>
</div>

<script>
(() => {
    const URL_CHAT = @json(route('admin.bi.chat'));
    const CSRF = @json(csrf_token());
    const KEY = 'bi-chat-history';
    const SUGESTOES = [
        'Qual a projeção de faturamento para o mês que vem?',
        'Se eu quiser faturar US$ 1M mês que vem, qual a melhor alternativa?',
        'Quais clientes que sumiram valem mais a pena reativar?',
        'Quais produtos estão com risco de faltar estoque?',
        'Como está o mês atual comparado com o ano passado?',
        'Qual vendedor cresceu e qual caiu nos últimos 90 dias?',
    ];

    const root = document.getElementById('bic');
    const log = document.getElementById('bicLog');
    const input = document.getElementById('bicInput');
    const send = document.getElementById('bicSend');
    let history = [];
    try { history = JSON.parse(sessionStorage.getItem(KEY) || '[]'); } catch (e) {}
    let busy = false;

    const esc = s => s.replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const inline = s => esc(s)
        .replace(/\*\*(.+?)\*\*/g, '<b>$1</b>')
        .replace(/(^|[^*])\*(?!\s)(.+?)\*/g, '$1<i>$2</i>')
        .replace(/`([^`]+)`/g, '<code>$1</code>');

    // Markdown mínimo: títulos, listas, tabelas, negrito/itálico, parágrafos.
    function md(text) {
        const lines = text.replace(/\r/g, '').split('\n');
        let html = '', list = null, para = [];
        const flushPara = () => { if (para.length) { html += '<p>' + para.map(inline).join('<br>') + '</p>'; para = []; } };
        const closeList = () => { if (list) { html += `</${list}>`; list = null; } };
        const cells = l => l.trim().replace(/^\||\|$/g, '').split('|').map(c => c.trim());
        for (let i = 0; i < lines.length; i++) {
            const l = lines[i];
            if (/^\s*\|.*\|\s*$/.test(l) && /^\s*\|?[\s:\-|]+\|?\s*$/.test(lines[i + 1] || '')) {
                flushPara(); closeList();
                html += '<table><thead><tr>' + cells(l).map(c => `<th>${inline(c)}</th>`).join('') + '</tr></thead><tbody>';
                i += 2;
                while (i < lines.length && /^\s*\|.*\|\s*$/.test(lines[i])) {
                    html += '<tr>' + cells(lines[i]).map(c => `<td>${inline(c)}</td>`).join('') + '</tr>';
                    i++;
                }
                html += '</tbody></table>'; i--;
                continue;
            }
            let m;
            if ((m = l.match(/^(#{1,4})\s+(.*)$/))) { flushPara(); closeList(); html += `<h${m[1].length}>${inline(m[2])}</h${m[1].length}>`; continue; }
            if ((m = l.match(/^\s*[-*•]\s+(.*)$/)) || (m = l.match(/^\s*\d+[.)]\s+(.*)$/))) {
                const t = /^\s*\d/.test(l) ? 'ol' : 'ul';
                flushPara(); if (list !== t) { closeList(); html += `<${t}>`; list = t; }
                html += `<li>${inline(m[1])}</li>`; continue;
            }
            if (/^\s*(---+|\*\*\*+)\s*$/.test(l)) { flushPara(); closeList(); html += '<hr>'; continue; }
            if (!l.trim()) { flushPara(); closeList(); continue; }
            closeList(); para.push(l);
        }
        flushPara(); closeList();
        return html;
    }

    function bubble(role, content, cls = '') {
        const div = document.createElement('div');
        div.className = `bic-msg ${role === 'user' ? 'user' : 'bot'} ${cls}`;
        if (role === 'user') div.textContent = content; else div.innerHTML = md(content);
        log.appendChild(div);
        log.scrollTop = log.scrollHeight;
        return div;
    }

    function render() {
        log.innerHTML = '';
        if (!history.length) {
            bubble('assistant', 'Oi! Pergunte o que quiser sobre as vendas. Eu olho o histórico mês a mês, o mês atual, produtos, marcas, vendedores, clientes que sumiram e o estoque.');
            const sugs = document.createElement('div');
            sugs.className = 'bic-sugs';
            SUGESTOES.forEach(s => {
                const b = document.createElement('button');
                b.type = 'button'; b.textContent = s;
                b.onclick = () => ask(s);
                sugs.appendChild(b);
            });
            log.appendChild(sugs);
            return;
        }
        history.forEach(m => bubble(m.role, m.content));
    }

    async function ask(q) {
        q = q.trim();
        if (!q || busy) return;
        if (!history.length) log.innerHTML = '';
        busy = true; send.disabled = true;
        bubble('user', q);
        const wait = bubble('assistant', 'Analisando os dados…', 'bic-typing');
        try {
            const r = await fetch(URL_CHAT, {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF},
                body: JSON.stringify({question: q, history}),
            });
            const j = await r.json().catch(() => ({}));
            if (!r.ok) throw new Error(j.message || (r.status === 429 ? 'Muitas perguntas seguidas — espere um minuto.' : `Erro ${r.status}`));
            wait.remove();
            history.push({role: 'user', content: q}, {role: 'assistant', content: j.answer});
            sessionStorage.setItem(KEY, JSON.stringify(history.slice(-40)));
            bubble('assistant', j.answer);
        } catch (e) {
            wait.remove();
            bubble('assistant', e.message, 'err');
        } finally {
            busy = false; send.disabled = false; input.focus();
        }
    }

    document.getElementById('bicOpen').onclick = () => { root.classList.add('open'); render(); input.focus(); };
    document.getElementById('bicClose').onclick = () => root.classList.remove('open');
    document.getElementById('bicClear').onclick = () => { history = []; sessionStorage.removeItem(KEY); render(); input.focus(); };
    document.getElementById('bicForm').onsubmit = e => { e.preventDefault(); const q = input.value; input.value = ''; input.style.height = ''; ask(q); };
    input.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); document.getElementById('bicForm').requestSubmit(); } });
    input.addEventListener('input', () => { input.style.height = ''; input.style.height = Math.min(input.scrollHeight, 160) + 'px'; });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && root.classList.contains('open')) root.classList.remove('open'); });
})();
</script>
