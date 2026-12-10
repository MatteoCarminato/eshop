@extends('layouts.app')

@section('title', 'Exportar lista de produtos')

@section('content')
    <div class="page-content">
        <div class="container-fluid">
            @include('admin.products.partials.style-admin')

            @if (session('error') || $errors->any())
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    @if (session('error'))
                        <div>{{ session('error') }}</div>
                    @endif
                    @foreach ($errors->all() as $erro)
                        <div>{{ $erro }}</div>
                    @endforeach
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
                </div>
            @endif

            <div class="pa">
                <div class="pa-head">
                    <div class="pa-crumb">
                        <a href="{{ route('dashboard') }}">Dashboard</a><span>›</span>
                        <a href="{{ route('products.index') }}">Produtos</a><span>›</span>
                        <a href="{{ route('products-admin.index') }}">Preços</a><span>›</span>
                        <b>Exportar</b>
                    </div>
                    <div class="pa-title">
                        <h1>Exportar lista</h1>
                        <span class="sub">
                            {{ $totalProdutos }} {{ $totalProdutos === 1 ? 'produto' : 'produtos' }} da listagem
                            em {{ $grupos->count() }} {{ $grupos->count() === 1 ? 'subgrupo' : 'subgrupos' }}
                        </span>
                        <div class="pa-toolbar">
                            <a href="{{ route('products-admin.index') }}" class="pa-act ghost">← Voltar pra grade</a>
                        </div>
                    </div>
                </div>

                <div class="pa-exp3" id="paCards">
                @if ($grupos->isEmpty())
                    <section class="pa-card pa-card-vazio">
                        <div class="pa-empty">
                            Nenhum produto com esses filtros — não há o que exportar.
                        </div>
                    </section>
                @else
                    {{-- Card 1: escolhe o que entra --}}
                    <section class="pa-card" data-card="produtos">
                        <span class="pa-rzx" data-rz="c1" title="Arraste pra mudar a largura · duplo clique volta ao padrão"></span>
                        <div class="pa-card-head">
                            <span class="pa-card-tit">Produtos</span>
                            <span class="pa-exp-info">{{ $totalProdutos }} na listagem</span>
                            <span class="pa-exp-info" style="margin-left:auto" title="Custo só leitura · Atacado editável">custo · atacado</span>
                            <button type="button" class="pa-chip" id="paAbrirTodos" title="Expande todos os grupos">Expandir</button>
                            <button type="button" class="pa-chip" id="paFecharTodos" title="Recolhe todos os grupos">Recolher</button>
                        </div>
                        {{-- Busca: só mostra/esconde linhas, não mexe na seleção. --}}
                        <div class="pa-exp-busca">
                            <span class="l">🔎</span>
                            <input type="text" id="paBuscaExp" placeholder="Buscar produto ou grupo…"
                                autocomplete="off" spellcheck="false">
                            <span class="pa-exp-info" id="paBuscaInfo"></span>
                            <button type="button" class="x" id="paBuscaExpX" title="Limpar busca (Esc)">✕</button>
                        </div>
                        <div class="pa-exp-lista" id="paLista">
                            @foreach ($grupos as $i => $grupo)
                                <label class="pa-sg {{ $grupo['sem_subgrupo'] ? 'orfao' : '' }}" data-nome="{{ $grupo['nome'] }}">
                                    {{-- Recolhe/expande o grupo; não mexe na seleção. --}}
                                    <button type="button" class="pa-sg-tog" aria-expanded="true"
                                        title="Recolher/expandir o grupo">▾</button>
                                    <input type="checkbox" class="pa-sg-chk" data-i="{{ $i }}">
                                    <span class="pa-sg-nome">{{ $grupo['nome'] }}</span>
                                    {{-- vira "3/12" quando o subgrupo está parcialmente marcado --}}
                                    <b class="pa-sg-cnt">0/{{ count($grupo['produtos']) }}</b>
                                </label>
                                <div class="pa-sg-itens">
                                    @foreach ($grupo['produtos'] as $j => $produto)
                                        <label class="pa-item">
                                            <input type="checkbox" class="pa-item-chk"
                                                data-g="{{ $i }}" data-i="{{ $j }}">
                                            <span>{{ $produto['nome'] }}</span>
                                            @if ($produto['preco'] <= 0)
                                                <span class="pa-pill al pa-sematac" title="Sem PREATAC no ERP — sairia como U$ 0,00">sem atacado</span>
                                            @endif
                                            <em title="Estoque">{{ $produto['estoque'] == (int) $produto['estoque']
                                                ? number_format($produto['estoque'], 0, ',', '.')
                                                : number_format($produto['estoque'], 2, ',', '.') }}</em>
                                            {{-- Custo só pra conferir; o atacado é editável e muda a
                                                 pré-visualização na hora. Vale só pra esta lista/PDF —
                                                 não grava no produto nem no ERP. --}}
                                            <i class="pa-custo" title="Custo (médio do ERP) — só leitura">{{ number_format($produto['custo'], 2, ',', '.') }}</i>
                                            <input type="text" class="pa-atac" inputmode="decimal" autocomplete="off" spellcheck="false"
                                                data-g="{{ $i }}" data-i="{{ $j }}"
                                                value="{{ number_format($produto['preco'], 2, ',', '.') }}"
                                                title="Preço de atacado desta lista (U$) — muda a pré-visualização, não grava no produto">
                                        </label>
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                    </section>

                    {{-- Card 2: exatamente o texto que vai pra área de transferência --}}
                    <section class="pa-card pa-exp-prev">
                            <div class="pa-card-head">
                                <span class="pa-card-tit">Pré-visualização</span>
                                <span class="pa-flab">atacado<span id="paAjRot"></span></span>
                                <span class="pa-exp-info" id="paLinhas"></span>
                                <button type="button" class="pa-act" id="paPdf"
                                    title="Catálogo em PDF (paisagem) com os produtos marcados">PDF</button>
                                <button type="button" class="pa-act" id="paCopiar">Copiar</button>
                            </div>
                            <pre class="pa-saida" id="paSaida"></pre>
                    </section>
                @endif

                    {{-- Card 3: filtros, à direita --}}
                    <aside class="pa-card pa-card-filtros" data-card="filtros">
                        <span class="pa-rzx esq" data-rz="c3" title="Arraste pra mudar a largura · duplo clique volta ao padrão"></span>
                        <div class="pa-card-head"><span class="pa-card-tit">Filtros</span></div>
                        <div class="pa-card-body pa-fcol">
                            {{-- Filtros: mudam quais produtos entram (padrão: todos).
                                 Recarregam a tela, por isso desmarcam a seleção manual. --}}
                            @foreach ([
                                'active' => ['Situação', ['1' => 'Ativos', '0' => 'Inativos', '' => 'Todos']],
                                'estoque' => ['Estoque', ['1' => 'Com estoque', '0' => 'Zerados', '' => 'Mostrar todos']],
                                'atacado' => ['Atacado', ['1' => 'Com preço', '0' => 'Sem preço', '' => 'Mostrar todos']],
                            ] as $chave => [$rotulo, $opcoes])
                                <div class="pa-fgrp">
                                    <span class="pa-flab">{{ $rotulo }}</span>
                                    @foreach ($opcoes as $v => $label)
                                        <a href="{{ route('products-admin.export', array_merge($filtros, [$chave => $v])) }}"
                                            class="pa-chip {{ (string) $filtros[$chave] === (string) $v ? 'on' : '' }}"
                                            style="text-decoration:none">{{ $label }}</a>
                                    @endforeach
                                </div>
                            @endforeach

                    <div class="pa-fgrp">
                    <span class="pa-flab">Lista</span>
                    @foreach ([
                        'preco' => ['Produto e preço', 'NOMPRO + preço de atacado'],
                        'produto' => ['Somente produto', 'Só o NOMPRO, sem número nenhum'],
                        'estoque' => ['Somente estoque', 'NOMPRO + quantidade, sem preço'],
                        'ambos' => ['Estoque e preço', 'NOMPRO + preço + quantidade'],
                    ] as $v => [$label, $dica])
                        <button type="button" class="pa-chip pa-modo {{ $v === 'preco' ? 'on' : '' }}"
                            data-modo="{{ $v }}" aria-pressed="{{ $v === 'preco' ? 'true' : 'false' }}"
                            title="{{ $dica }}">{{ $label }}</button>
                    @endforeach

                    </div>

                    <div class="pa-fgrp pa-frow">
                    <span class="pa-flab">Ajuste de valor</span>
                    <span class="pa-aj" id="paAj">
                        <i id="paAjSinal">%</i>
                        <input type="text" id="paAjVal" value="0" inputmode="decimal"
                            autocomplete="off" spellcheck="false"
                            title="Negativo desconta, positivo acresce. Vale só nesta lista — não grava no produto.">
                    </span>
                    <button type="button" class="pa-chip on pa-ajm" data-ajuste="pct" aria-pressed="true"
                        title="Valor percentual">%</button>
                    <button type="button" class="pa-chip pa-ajm" data-ajuste="fixo" aria-pressed="false"
                        id="paAjFixo" title="Valor fixo na moeda da lista">U$</button>

                    </div>

                    <div class="pa-fgrp pa-frow">
                    <span class="pa-flab">Moeda</span>
                    <button type="button" class="pa-chip on pa-moe" data-moeda="usd" aria-pressed="true"
                        title="Preço em dólar, como está no ERP">U$</button>
                    <button type="button" class="pa-chip pa-moe" data-moeda="brl" aria-pressed="false"
                        title="Converte o preço pra real pela cotação informada">R$</button>
                    <span class="pa-aj" id="paCot" style="display:none">
                        <i>cotação</i>
                        <input type="text" id="paCotVal" value="" inputmode="decimal" placeholder="5,40"
                            autocomplete="off" spellcheck="false"
                            title="Quantos reais vale 1 dólar. O preço em U$ é multiplicado por ela.">
                    </span>

                    </div>

                    <div class="pa-fgrp pa-frow">
                    <span class="pa-flab">Subgrupos</span>
                    <button type="button" class="pa-chip" id="paTodos">Todos</button>
                    <button type="button" class="pa-chip" id="paNenhum">Nenhum</button>

                    </div>

                    <span class="pa-cnt" id="paResumo"></span>
                        </div>
                    </aside>

                </div>
                {{-- Altura dos três cards de uma vez. --}}
                <div class="pa-rzy" id="paCardsAlt" title="Arraste pra mudar a altura dos cards · duplo clique volta ao padrão"></div>

                @unless ($grupos->isEmpty())

                    {{-- O PDF sai por POST: a seleção pode ter centenas de ids, que
                         não caberiam numa query string. O form é preenchido na hora
                         do clique com o que está marcado. --}}
                    <form method="POST" action="{{ route('products-admin.export-pdf') }}"
                        id="paPdfForm" target="_blank" style="display:none">
                        @csrf
                        {{-- Os filtros da grade vão junto: o PDF relê os produtos
                             do banco e aplica os mesmos, senão "Mostrar todos"
                             viraria "Com estoque" no PDF. --}}
                        @foreach ($filtros as $chave => $valor)
                            <input type="hidden" name="{{ $chave }}" value="{{ $valor }}">
                        @endforeach
                        <input type="hidden" name="modo" id="paPdfModo">
                        <input type="hidden" name="ajuste_tipo" id="paPdfAjTipo">
                        <input type="hidden" name="ajuste_valor" id="paPdfAjVal">
                        <input type="hidden" name="moeda" id="paPdfMoeda">
                        <input type="hidden" name="cotacao" id="paPdfCot">
                        <span id="paPdfPrecos"></span>
                        <span id="paPdfIds"></span>
                    </form>

                    <div class="pa-foot">
                        <span class="l">Formato</span>
                        <span>nome do subgrupo, depois <b>NOMPRO</b> + preço em <b>U$</b> ou <b>R$</b> (pela cotação)</span>
                        <span>preço de <b>atacado</b> (PREATAC)</span>
                        <span>estoque sai entre parênteses, ex.: <b>(14)</b></span>
                        <span>o ajuste vale <b>só nesta lista</b> — não grava no produto</span>
                        <span><b>PDF</b>: catálogo em paisagem com os mesmos produtos marcados</span>
                        <span>arraste as <b>bordas dos cards</b> pra mudar o tamanho (fica salvo)</span>
                        <span style="margin-left:auto">Todos os produtos por padrão (filtros à direita)</span>
                    </div>
                @endunless
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            const saida = document.getElementById('paSaida');
            if (!saida) return;

            const grupos   = @json($grupos);
            const lista    = document.getElementById('paLista');
            const btCopiar = document.getElementById('paCopiar');
            const btPdf    = document.getElementById('paPdf');
            const resumo   = document.getElementById('paResumo');
            const linhas   = document.getElementById('paLinhas');
            const inpAj    = document.getElementById('paAjVal');
            const sinalAj  = document.getElementById('paAjSinal');
            const rotuloAj = document.getElementById('paAjRot');
            const inpCot   = document.getElementById('paCotVal');
            const caixaCot = document.getElementById('paCot');
            const btAjFixo = document.getElementById('paAjFixo');

            // Checkboxes indexados na carga: a lista inteira é estática, então
            // não vale varrer o DOM a cada tecla do ajuste.
            const chkGrupo = Array.from(lista.querySelectorAll('.pa-sg-chk'));
            const chkItens = chkGrupo.map((_, gi) =>
                Array.from(lista.querySelectorAll('.pa-item-chk[data-g="' + gi + '"]')));
            const contador = Array.from(lista.querySelectorAll('.pa-sg-cnt'));
            const campos   = Array.from(lista.querySelectorAll('.pa-atac'));

            const totalProdutos = chkItens.reduce((t, g) => t + g.length, 0);

            // O que cada linha carrega. As quatro combinações têm nome próprio
            // na tela em vez de dois botões soltos de preço e estoque.
            const MODOS = {
                preco:   { preco: true,  estoque: false },
                produto: { preco: false, estoque: false },
                estoque: { preco: false, estoque: true },
                ambos:   { preco: true,  estoque: true },
            };

            let modo = 'preco';
            let tipoAjuste = 'pct';   // 'pct' = percentual, 'fixo' = na moeda da lista
            let moeda = 'usd';        // 'usd' = atacado cru, 'brl' = atacado × cotação

            const simbolo = () => moeda === 'brl' ? 'R$' : 'U$';

            // U$ 1.190,00 — formato pt-BR (ponto no milhar, vírgula nos centavos),
            // que é como a lista é lida do outro lado.
            const fmtPreco = v => simbolo() + ' ' + v.toLocaleString('pt-BR', {
                minimumFractionDigits: 2, maximumFractionDigits: 2,
            });

            const fmtNum = v => v.toLocaleString('pt-BR', {
                minimumFractionDigits: 2, maximumFractionDigits: 2,
            });

            // Estoque é inteiro na prática (decimal no banco por causa do ERP):
            // só mostra casas se existirem.
            const fmtEstoque = v => v.toLocaleString('pt-BR', { maximumFractionDigits: 2 });

            // ---- ajuste de valor ------------------------------------------------
            // Aceita vírgula ou ponto e sinal: "-20" tira 20%, "-20,5" idem com
            // meio por cento. Lixo digitado vale 0 (nenhum ajuste) em vez de NaN.
            function valorAjuste() {
                const n = parseFloat(String(inpAj.value).replace(/\s/g, '').replace(',', '.'));
                return Number.isFinite(n) ? n : 0;
            }

            // ---- moeda -----------------------------------------------------------
            // Cotação = quantos reais vale 1 dólar. Inválida/vazia vale 0, e em
            // R$ isso trava a exportação (ver faltaCotacao) em vez de zerar tudo.
            function valorCotacao() {
                const n = parseFloat(String(inpCot.value).replace(/\s/g, '').replace(',', '.'));
                return Number.isFinite(n) && n > 0 ? n : 0;
            }

            const faltaCotacao = () => MODOS[modo].preco && moeda === 'brl' && valorCotacao() === 0;

            // Converte primeiro e ajusta depois: assim o ajuste fixo é na moeda
            // que sai na lista ("+10" em R$ soma 10 reais, não 10 dólares).
            // Nunca devolve negativo: 100% de desconto zera, não inverte o preço.
            function ajustar(preco) {
                const base = moeda === 'brl' ? preco * valorCotacao() : preco;
                const a = valorAjuste();
                const novo = a === 0 ? base : (tipoAjuste === 'pct' ? base * (1 + a / 100) : base + a);
                return Math.max(0, Math.round(novo * 100) / 100);
            }

            function rotuloAjuste() {
                const partes = [];
                if (moeda === 'brl' && valorCotacao() > 0) {
                    partes.push('R$ (cotação ' + valorCotacao().toLocaleString('pt-BR', { maximumFractionDigits: 4 }) + ')');
                }
                const a = valorAjuste();
                if (a !== 0) {
                    const sinal = a > 0 ? '+' : '−';
                    const abs = Math.abs(a).toLocaleString('pt-BR', { maximumFractionDigits: 2 });
                    partes.push(tipoAjuste === 'pct' ? sinal + abs + '%' : sinal + simbolo() + ' ' + abs);
                }
                return partes.map(p => ' · ' + p).join('');
            }

            // ---- texto da lista -------------------------------------------------
            // Negrito do WhatsApp: texto entre asteriscos.
            // Sem trim, espaço colado no asterisco quebra o negrito.
            const negrito = t => '*' + String(t).trim() + '*';

            // "BLUE *U$ 1.215,00* (138)" — preço e estoque entram conforme o modo.
            function linhaDe(p) {
                const partes = [p.nome];
                if (MODOS[modo].preco) partes.push(negrito(fmtPreco(ajustar(p.preco))));
                if (MODOS[modo].estoque) partes.push('(' + fmtEstoque(p.estoque) + ')');
                return partes.join(' ');
            }

            // Só o que está marcado, produto a produto. Subgrupo sem nenhum item
            // marcado sai da lista inteiro, sem deixar o nome órfão.
            const selecao = () => grupos
                .map((g, gi) => ({
                    nome: g.nome,
                    produtos: g.produtos.filter((p, pi) => chkItens[gi][pi].checked),
                }))
                .filter(g => g.produtos.length > 0);

            function montarTexto() {
                // Cada bloco é "subgrupo (em negrito) + itens"; os blocos são
                // separados por duas linhas em branco.
                return selecao().map(g => {
                    const itens = g.produtos.map(linhaDe);
                    return [negrito(g.nome), ...itens].join('\n');
                }).join('\n\n\n');
            }

            // ---- pintura --------------------------------------------------------
            function render() {
                const bloqueado = faltaCotacao();
                const texto = bloqueado ? '' : montarTexto();
                saida.textContent = bloqueado ? 'Informe a cotação do dólar pra converter os preços em R$.' : texto;
                saida.classList.toggle('dim', bloqueado);

                const sel = selecao();
                const nProdutos = sel.reduce((t, g) => t + g.produtos.length, 0);
                resumo.textContent = nProdutos === 0
                    ? 'nada selecionado'
                    : sel.length + ' de ' + grupos.length + ' subgrupos · '
                        + nProdutos + ' de ' + totalProdutos + ' produtos';
                linhas.textContent = texto === '' ? '' : texto.split('\n').length + ' linhas';
                rotuloAj.textContent = MODOS[modo].preco ? rotuloAjuste() : '';

                btCopiar.disabled = texto === '';
                btCopiar.classList.toggle('dim', texto === '');
                btPdf.disabled = nProdutos === 0 || bloqueado;
                btPdf.classList.toggle('dim', nProdutos === 0 || bloqueado);
            }

            // Marca do subgrupo = resumo dos filhos: cheio, vazio ou traço (parcial).
            function sincronizarGrupo(gi) {
                const itens = chkItens[gi];
                const n = itens.filter(c => c.checked).length;

                chkGrupo[gi].checked = n > 0;
                chkGrupo[gi].indeterminate = n > 0 && n < itens.length;
                contador[gi].textContent = n === itens.length ? itens.length : n + '/' + itens.length;
            }

            // ---- eventos --------------------------------------------------------
            lista.addEventListener('change', e => {
                const alvo = e.target;

                if (alvo.classList.contains('pa-sg-chk')) {
                    const gi = Number(alvo.dataset.i);
                    chkItens[gi].forEach(c => c.checked = alvo.checked);
                    sincronizarGrupo(gi);
                    render();
                    return;
                }

                if (alvo.classList.contains('pa-item-chk')) {
                    sincronizarGrupo(Number(alvo.dataset.g));
                    render();
                }
            });

            // ---- atacado editável ----------------------------------------------
            // O campo é o atacado em U$ desta lista (antes de moeda/ajuste). Cada
            // tecla atualiza o preço no `grupos` e repinta só a pré-visualização
            // — o campo em si não é reescrito, pra não brigar com o cursor.
            // "1.215,50", "1215,5" e "1215.5" valem o mesmo; lixo vale 0.
            function lerPreco(txt) {
                let t = String(txt).replace(/[^\d.,-]/g, '');
                if (t.includes(',')) t = t.replace(/\./g, '').replace(',', '.');
                const n = parseFloat(t);
                return Number.isFinite(n) && n > 0 ? Math.round(n * 100) / 100 : 0;
            }

            const produtoDo = campo => grupos[campo.dataset.g].produtos[campo.dataset.i];

            lista.addEventListener('input', e => {
                if (!e.target.classList.contains('pa-atac')) return;
                const p = produtoDo(e.target);
                p.preco = lerPreco(e.target.value);
                const pill = e.target.closest('.pa-item').querySelector('.pa-sematac');
                if (pill) pill.style.display = p.preco > 0 ? 'none' : '';
                render();
            });

            // Entrar seleciona tudo (digitar substitui); sair reformata.
            lista.addEventListener('focusin', e => {
                if (e.target.classList.contains('pa-atac')) e.target.select();
            });
            lista.addEventListener('focusout', e => {
                if (e.target.classList.contains('pa-atac')) e.target.value = fmtNum(produtoDo(e.target).preco);
            });

            // Enter/↓ desce pro próximo atacado visível, ↑ sobe; Esc volta o do ERP.
            const ORIGINAL = campos.map(c => produtoDo(c).preco);
            lista.addEventListener('keydown', e => {
                const c = e.target;
                if (!c.classList.contains('pa-atac')) return;
                if (e.key === 'Escape') {
                    c.value = fmtNum(ORIGINAL[campos.indexOf(c)]);
                    c.dispatchEvent(new Event('input', { bubbles: true }));
                    c.select();
                    return;
                }
                const passo = (e.key === 'Enter' || e.key === 'ArrowDown') ? 1 : (e.key === 'ArrowUp' ? -1 : 0);
                if (!passo) return;
                e.preventDefault();
                const visiveis = campos.filter(x => x.offsetParent !== null);
                const prox = visiveis[visiveis.indexOf(c) + passo];
                if (prox) prox.focus();
            });
            // Clicar no campo não pode marcar/desmarcar o produto pelo <label>.
            lista.addEventListener('click', e => {
                if (e.target.classList.contains('pa-atac')) e.preventDefault();
            });

            function marcarTudo(on) {
                chkItens.forEach((itens, gi) => {
                    itens.forEach(c => c.checked = on);
                    sincronizarGrupo(gi);
                });
                render();
            }

            document.getElementById('paTodos').addEventListener('click', () => marcarTudo(true));
            document.getElementById('paNenhum').addEventListener('click', () => marcarTudo(false));

            document.querySelectorAll('.pa-modo').forEach(bt => {
                bt.addEventListener('click', () => {
                    modo = bt.dataset.modo;
                    document.querySelectorAll('.pa-modo').forEach(o => {
                        const on = o === bt;
                        o.classList.toggle('on', on);
                        o.setAttribute('aria-pressed', on ? 'true' : 'false');
                    });
                    // Sem preço na linha, o ajuste e a moeda não têm o que fazer.
                    document.getElementById('paAj').classList.toggle('dim', !MODOS[modo].preco);
                    caixaCot.classList.toggle('dim', !MODOS[modo].preco);
                    render();
                });
            });

            document.querySelectorAll('.pa-ajm').forEach(bt => {
                bt.addEventListener('click', () => {
                    tipoAjuste = bt.dataset.ajuste;
                    document.querySelectorAll('.pa-ajm').forEach(o => {
                        const on = o === bt;
                        o.classList.toggle('on', on);
                        o.setAttribute('aria-pressed', on ? 'true' : 'false');
                    });
                    sinalAj.textContent = tipoAjuste === 'pct' ? '%' : simbolo();
                    render();
                });
            });

            // Cotação lembrada entre visitas: costuma ser a mesma do dia inteiro.
            try { inpCot.value = localStorage.getItem('paExportCotacao') || ''; } catch (e) { /* sem storage */ }

            document.querySelectorAll('.pa-moe').forEach(bt => {
                bt.addEventListener('click', () => {
                    moeda = bt.dataset.moeda;
                    document.querySelectorAll('.pa-moe').forEach(o => {
                        const on = o === bt;
                        o.classList.toggle('on', on);
                        o.setAttribute('aria-pressed', on ? 'true' : 'false');
                    });
                    caixaCot.style.display = moeda === 'brl' ? '' : 'none';
                    btAjFixo.textContent = simbolo();
                    if (tipoAjuste === 'fixo') sinalAj.textContent = simbolo();
                    if (moeda === 'brl' && valorCotacao() === 0) inpCot.focus();
                    render();
                });
            });

            inpCot.addEventListener('input', () => {
                try { localStorage.setItem('paExportCotacao', inpCot.value); } catch (e) { /* sem storage */ }
                render();
            });
            inpCot.addEventListener('focus', () => inpCot.select());
            inpCot.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });

            // Entrar no campo tira o 0: digitar "20" com o 0 já lá daria "020", e
            // o zero não é um valor que alguém quis escrever, é o estado "sem
            // ajuste". Com valor de verdade, seleciona tudo — digitar substitui.
            inpAj.addEventListener('focus', () => {
                if (valorAjuste() === 0) { inpAj.value = ''; return; }
                inpAj.select();
            });

            // Sair com o campo em branco volta pro 0 (= sem ajuste), pra não
            // ficar um campo vazio sem significado na tela.
            inpAj.addEventListener('blur', () => {
                if (String(inpAj.value).trim() === '') { inpAj.value = '0'; render(); }
            });

            inpAj.addEventListener('input', render);
            // Enter num input solto submeteria algum form vizinho — aqui não há o
            // que submeter, a lista é toda client-side.
            inpAj.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });

            function avisar(texto, erro) {
                btCopiar.textContent = texto;
                btCopiar.classList.toggle('ok', !erro);
                btCopiar.classList.toggle('ruim', !!erro);
                setTimeout(() => {
                    btCopiar.textContent = 'Copiar';
                    btCopiar.classList.remove('ok', 'ruim');
                }, 1600);
            }

            btCopiar.addEventListener('click', () => {
                const texto = montarTexto();
                if (texto === '') return;

                // clipboard API exige contexto seguro (https ou localhost);
                // o execCommand cobre o resto.
                const fallback = () => {
                    const ta = document.createElement('textarea');
                    ta.value = texto;
                    ta.setAttribute('readonly', '');
                    ta.style.position = 'fixed';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.select();
                    let ok = false;
                    try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
                    document.body.removeChild(ta);
                    avisar(ok ? 'Copiado!' : 'Falhou — copie à mão', !ok);
                };

                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(texto).then(() => avisar('Copiado!', false), fallback);
                } else {
                    fallback();
                }
            });

            // ---- PDF ------------------------------------------------------------
            // Mesma seleção e mesmo ajuste da pré-visualização; o servidor relê os
            // produtos por id e monta o catálogo (ver ProductAdminController@exportPdf).
            btPdf.addEventListener('click', () => {
                const ids = selecao().flatMap(g => g.produtos.map(p => p.id));
                if (ids.length === 0 || faltaCotacao()) return;

                const form = document.getElementById('paPdfForm');
                document.getElementById('paPdfModo').value = modo;
                document.getElementById('paPdfAjTipo').value = tipoAjuste;
                // Sem preço na linha, o ajuste não se aplica — nem no PDF.
                document.getElementById('paPdfAjVal').value = MODOS[modo].preco ? valorAjuste() : 0;
                document.getElementById('paPdfMoeda').value = MODOS[modo].preco ? moeda : 'usd';
                document.getElementById('paPdfCot').value = valorCotacao();
                // Atacado editado na tela vai junto (em U$, antes de moeda/ajuste).
                document.getElementById('paPdfPrecos').innerHTML = selecao()
                    .flatMap(g => g.produtos)
                    .map(p => '<input type="hidden" name="precos[' + p.id + ']" value="' + p.preco + '">')
                    .join('');
                document.getElementById('paPdfIds').innerHTML = ids
                    .map(id => '<input type="hidden" name="ids[]" value="' + id + '">')
                    .join('');
                form.submit();
            });

            // Abre com tudo desmarcado: escolhe-se o que entra na lista.
            chkGrupo.forEach((_, gi) => sincronizarGrupo(gi));
            render();
        })();
    </script>
    <script>
        // Grupos recolhíveis na lista de Produtos. Recolher só esconde os itens:
        // a seleção, a prévia e o PDF continuam iguais. O estado fica salvo
        // por nome de grupo no localStorage.
        (function () {
            const lista = document.getElementById('paLista');
            if (!lista) return;

            const CHAVE = 'pa:exportar:recolhidos';
            let recolhidos = new Set();
            try { recolhidos = new Set(JSON.parse(localStorage.getItem(CHAVE) || '[]')); } catch (e) {}

            const cabecalhos = Array.from(lista.querySelectorAll('.pa-sg'));

            function definir(sg, fechado) {
                sg.classList.toggle('fechado', fechado);
                const bt = sg.querySelector('.pa-sg-tog');
                if (bt) bt.setAttribute('aria-expanded', fechado ? 'false' : 'true');
                if (fechado) recolhidos.add(sg.dataset.nome);
                else recolhidos.delete(sg.dataset.nome);
            }

            function gravar() {
                try {
                    if (recolhidos.size === 0) localStorage.removeItem(CHAVE);
                    else localStorage.setItem(CHAVE, JSON.stringify(Array.from(recolhidos)));
                } catch (e) {}
            }

            cabecalhos.forEach(sg => {
                if (recolhidos.has(sg.dataset.nome)) definir(sg, true);
                const bt = sg.querySelector('.pa-sg-tog');
                bt.addEventListener('click', e => {
                    // O botão está dentro do <label>: sem isso, o clique
                    // também marcaria/desmarcaria o grupo.
                    e.preventDefault();
                    e.stopPropagation();
                    definir(sg, !sg.classList.contains('fechado'));
                    gravar();
                });
            });

            const todos = fechado => () => { cabecalhos.forEach(sg => definir(sg, fechado)); gravar(); };

            // ---- busca por produto ou grupo ------------------------------------
            // Sem acento e sem caixa. Termo no nome do grupo mostra o grupo todo;
            // senão, só os produtos que batem. Durante a busca os grupos abrem
            // (classe `buscando`), sem perder o estado de recolhido salvo.
            const busca = document.getElementById('paBuscaExp');
            const buscaX = document.getElementById('paBuscaExpX');
            const buscaInfo = document.getElementById('paBuscaInfo');
            const norm = t => (t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
            const blocos = cabecalhos.map(sg => ({
                sg,
                itens: sg.nextElementSibling,
                nome: norm(sg.dataset.nome),
                prods: Array.from(sg.nextElementSibling.querySelectorAll('.pa-item'))
                    .map(el => ({ el, nome: norm(el.querySelector('span').textContent) })),
            }));

            function filtrar() {
                const termos = norm(busca.value).split(/\s+/).filter(Boolean);
                const bate = txt => termos.every(t => txt.includes(t));
                lista.classList.toggle('buscando', termos.length > 0);
                let achados = 0;
                blocos.forEach(b => {
                    const grupoInteiro = termos.length === 0 || bate(b.nome);
                    let visiveis = 0;
                    b.prods.forEach(p => {
                        const ok = grupoInteiro || bate(p.nome + ' ' + b.nome);
                        p.el.classList.toggle('pa-oculto', !ok);
                        if (ok) visiveis++;
                    });
                    b.sg.classList.toggle('pa-oculto', visiveis === 0);
                    b.itens.classList.toggle('pa-oculto', visiveis === 0);
                    achados += visiveis;
                });
                buscaInfo.textContent = termos.length ? achados + (achados === 1 ? ' produto' : ' produtos') : '';
                buscaX.style.visibility = busca.value ? 'visible' : 'hidden';
            }

            if (busca) {
                busca.addEventListener('input', filtrar);
                busca.addEventListener('keydown', e => {
                    if (e.key === 'Escape') { busca.value = ''; filtrar(); }
                });
                buscaX.addEventListener('click', () => { busca.value = ''; filtrar(); busca.focus(); });
                // "/" foca a busca (fora de campos de texto), como na grade.
                document.addEventListener('keydown', e => {
                    if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
                    const t = e.target;
                    if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.isContentEditable)) return;
                    e.preventDefault();
                    busca.focus();
                });
                filtrar();
            }
            const btAbrir = document.getElementById('paAbrirTodos');
            const btFechar = document.getElementById('paFecharTodos');
            if (btAbrir) btAbrir.addEventListener('click', todos(false));
            if (btFechar) btFechar.addEventListener('click', todos(true));
        })();
    </script>
    <script>
        // Tamanho dos cards (largura de Produtos e Filtros, altura dos três):
        // preferência de quem usa, guardada no localStorage como a ordem e a
        // largura das colunas da grade. A Pré-visualização fica com o que sobra.
        (function () {
            const box = document.getElementById('paCards');
            const alt = document.getElementById('paCardsAlt');
            if (!box) return;

            const CHAVE = 'pa:exportar:cards';
            const MIN = { c1: 220, c3: 180, h: 160 };
            let medidas = {};
            try {
                const salvo = JSON.parse(localStorage.getItem(CHAVE) || '{}');
                if (salvo && typeof salvo === 'object') {
                    ['c1', 'c3', 'h'].forEach(k => {
                        if (Number(salvo[k]) >= MIN[k]) medidas[k] = Number(salvo[k]);
                    });
                }
            } catch (e) {}

            function aplicar() {
                box.style.setProperty('--c1', medidas.c1 ? medidas.c1 + 'px' : '');
                box.style.setProperty('--c3', medidas.c3 ? medidas.c3 + 'px' : '');
                box.style.setProperty('--hh', medidas.h ? medidas.h + 'px' : '');
                box.classList.toggle('pa-hfix', !!medidas.h);
                if (!medidas.c1) box.style.removeProperty('--c1');
                if (!medidas.c3) box.style.removeProperty('--c3');
                if (!medidas.h) box.style.removeProperty('--hh');
            }

            function gravar() {
                try {
                    if (Object.keys(medidas).length === 0) localStorage.removeItem(CHAVE);
                    else localStorage.setItem(CHAVE, JSON.stringify(medidas));
                } catch (e) {}
            }

            // Arrasto genérico: `medir` devolve o valor inicial, `calc` o novo a
            // partir do deslocamento do ponteiro.
            function arrastar(alca, chave, medir, calc, cursor) {
                alca.addEventListener('dblclick', () => {
                    delete medidas[chave];
                    aplicar();
                    gravar();
                });
                alca.addEventListener('mousedown', e => {
                    if (e.button !== 0) return;
                    e.preventDefault();
                    const x0 = e.clientX, y0 = e.clientY, v0 = medir();
                    document.body.classList.add('pa-redim');
                    document.body.style.setProperty('--pa-cursor', cursor);
                    const mover = ev => {
                        medidas[chave] = Math.max(MIN[chave], Math.round(calc(v0, ev.clientX - x0, ev.clientY - y0)));
                        aplicar();
                    };
                    const soltar = () => {
                        document.removeEventListener('mousemove', mover);
                        document.removeEventListener('mouseup', soltar);
                        document.body.classList.remove('pa-redim');
                        gravar();
                    };
                    document.addEventListener('mousemove', mover);
                    document.addEventListener('mouseup', soltar);
                });
            }

            const card = nome => box.querySelector('[data-card="' + nome + '"]');
            box.querySelectorAll('.pa-rzx').forEach(alca => {
                const k = alca.dataset.rz;
                const el = alca.closest('.pa-card');
                // Produtos cresce puxando a borda direita; Filtros, a esquerda.
                arrastar(alca, k, () => el.offsetWidth,
                    k === 'c1' ? (v, dx) => v + dx : (v, dx) => v - dx, 'col-resize');
            });

            if (alt) {
                // A altura vale pra área rolável dos cards (lista, texto, filtros).
                const area = () => box.querySelector('.pa-exp-lista, .pa-fcol, .pa-empty');
                arrastar(alt, 'h', () => (area() ? area().offsetHeight : 400), (v, dx, dy) => v + dy, 'row-resize');
            }

            aplicar();
        })();
    </script>
@endpush
