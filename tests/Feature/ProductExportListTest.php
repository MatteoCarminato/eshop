<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductSubgroup;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tela de exportação da lista de produtos com estoque, agrupada por subgrupo
 * (GET products-admin/export).
 */
class ProductExportListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['name' => 'Catálogo Export', 'is_admin' => false]);
        $role->syncModules(['products.view']);

        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
    }

    protected function subgroup(string $name, int $code): ProductSubgroup
    {
        return ProductSubgroup::create([
            'recno' => $code,
            'code' => $code,
            'name' => $name,
            'slug' => \Illuminate\Support\Str::slug($name) . '-' . $code,
            'active' => true,
        ]);
    }

    /**
     * `$atacado` é o PREATAC (wholesale_price) — é ele que a exportação usa.
     * O `price` (PRECO3) é gravado de propósito com outro valor, pra o teste
     * falhar se a tela voltar a ler a coluna errada.
     */
    protected function product(string $short, float $atacado, float $stock, ?ProductSubgroup $sg): Product
    {
        static $n = 0;
        $n++;

        return Product::create([
            'name' => "PRODUTO LONGO {$n}",
            'short_name' => $short,
            'slug' => "produto-{$n}",
            'price' => $atacado + 100,
            'wholesale_price' => $atacado,
            'stock' => $stock,
            'store_stock' => $stock,
            'active' => true,
            'product_subgroup_id' => $sg?->id,
        ]);
    }

    public function test_filtro_com_estoque_lista_so_quem_tem_saldo(): void
    {
        $sg = $this->subgroup('17 256GB LL', 1);
        $this->product('BLUE', 885, 1, $sg);
        $this->product('BLACK', 815, 0, $sg);   // sem estoque: fica fora

        $response = $this->get(route('products-admin.export', ['estoque' => '1']))->assertOk();

        $grupos = $response->viewData('grupos');
        $this->assertCount(1, $grupos);
        $this->assertSame('17 256GB LL', $grupos[0]['nome']);
        $this->assertCount(1, $grupos[0]['produtos']);
        $this->assertSame('BLUE', $grupos[0]['produtos'][0]['nome']);
        $this->assertSame(885.0, $grupos[0]['produtos'][0]['preco']);
        $this->assertSame(1, $response->viewData('totalProdutos'));
    }

    public function test_estoque_e_so_o_da_loja_armando_atacado(): void
    {
        $sg = $this->subgroup('17 256GB LL', 1);
        $naLoja = $this->product('BLUE', 885, 3, $sg);
        $naLoja->update(['stock' => 10]);   // soma dos depósitos é maior que a loja
        $foraDaLoja = $this->product('BLACK', 815, 0, $sg);
        $foraDaLoja->update(['stock' => 1]); // saldo só em outro depósito: fica fora

        $grupos = $this->get(route('products-admin.export', ['estoque' => '1']))->assertOk()->viewData('grupos');

        $this->assertCount(1, $grupos[0]['produtos']);
        $this->assertSame('BLUE', $grupos[0]['produtos'][0]['nome']);
        $this->assertSame(3.0, $grupos[0]['produtos'][0]['estoque']);
    }

    public function test_agrupa_por_subgrupo_em_ordem_alfabetica(): void
    {
        $promax = $this->subgroup('18 PROMAX 256GB LL', 2);
        $pro = $this->subgroup('18 PRO 256GB LL', 3);
        $dezessete = $this->subgroup('17 256GB LL', 4);

        $this->product('BLACK', 1430, 2, $promax);
        $this->product('SILVER', 1290, 1, $pro);
        $this->product('BLUE', 885, 1, $dezessete);

        $grupos = $this->get(route('products-admin.export'))->assertOk()->viewData('grupos');

        $this->assertSame(
            ['17 256GB LL', '18 PRO 256GB LL', '18 PROMAX 256GB LL'],
            $grupos->pluck('nome')->all(),
        );
    }

    public function test_ordena_produtos_por_nome_dentro_do_subgrupo(): void
    {
        $sg = $this->subgroup('18 PROMAX 256GB LL', 5);
        $this->product('SILVER', 1440, 1, $sg);
        $this->product('BLACK', 1430, 1, $sg);
        $this->product('GLACIER', 1460, 1, $sg);
        $this->product('BURGUNDY', 1800, 1, $sg);

        $grupos = $this->get(route('products-admin.export'))->assertOk()->viewData('grupos');

        $this->assertSame(
            ['BLACK', 'BURGUNDY', 'GLACIER', 'SILVER'],
            array_column($grupos[0]['produtos'], 'nome'),
        );
    }

    public function test_produtos_sem_subgrupo_vao_para_um_bloco_no_fim(): void
    {
        $sg = $this->subgroup('ZZZ ULTIMO ALFABETICAMENTE', 6);
        $this->product('ALGO', 100, 1, $sg);
        $this->product('ORFAO', 50, 1, null);

        $grupos = $this->get(route('products-admin.export'))->assertOk()->viewData('grupos');

        $this->assertCount(2, $grupos);
        $this->assertSame('ZZZ ULTIMO ALFABETICAMENTE', $grupos[0]['nome']);
        $this->assertSame('SEM SUBGRUPO', $grupos[1]['nome']);
        $this->assertTrue($grupos[1]['sem_subgrupo']);
    }

    public function test_cai_para_o_nome_longo_quando_nao_tem_nompro(): void
    {
        $sg = $this->subgroup('GERAL', 7);
        $p = $this->product('TEMP', 10, 1, $sg);
        $p->update(['short_name' => null]);

        $grupos = $this->get(route('products-admin.export'))->assertOk()->viewData('grupos');

        $this->assertSame($p->fresh()->name, $grupos[0]['produtos'][0]['nome']);
    }

    public function test_tela_vazia_quando_o_filtro_nao_deixa_nada(): void
    {
        $sg = $this->subgroup('GERAL', 8);
        $this->product('BLUE', 885, 0, $sg);

        $this->get(route('products-admin.export', ['estoque' => '1']))
            ->assertOk()
            ->assertSee('não há o que exportar', false);
    }

    public function test_a_grade_tem_o_botao_de_exportar(): void
    {
        $this->get(route('products-admin.index'))
            ->assertOk()
            ->assertSee(route('products-admin.export'), false)
            ->assertSee('Exportar');
    }

    /**
     * A tela de exportação tem o botão de PDF e o form que leva a seleção
     * pro servidor (ver ProductAdminController@exportPdf).
     */
    public function test_tela_de_exportacao_tem_a_saida_em_pdf(): void
    {
        $this->product('BLUE', 885, 1, $this->subgroup('17 256GB LL', 1));

        $this->get(route('products-admin.export'))
            ->assertOk()
            ->assertSee('id="paPdf"', false)
            ->assertSee(route('products-admin.export-pdf'), false);
    }

    public function test_usa_preatac_e_nao_preco3(): void
    {
        $sg = $this->subgroup('17 256GB LL', 20);

        $p = $this->product('BLUE', 885, 1, $sg);
        $this->assertSame(985.0, (float) $p->price, 'o helper grava PRECO3 diferente de propósito');

        $grupos = $this->get(route('products-admin.export'))->assertOk()->viewData('grupos');

        $this->assertSame(885.0, $grupos[0]['produtos'][0]['preco']);
    }

    public function test_sinaliza_produto_sem_preco_de_atacado(): void
    {
        $sg = $this->subgroup('GERAL', 21);
        $this->product('SEM ATACADO', 0, 1, $sg);

        // O padrão da exportação mostra tudo, inclusive os sem preço.
        $this->get(route('products-admin.export'))
            ->assertOk()
            ->assertSee('sem atacado');
    }

    /**
     * Exportar abre com todos os produtos; os filtros da tela restringem.
     */
    public function test_exportacao_mostra_tudo_e_filtra_pelos_chips(): void
    {
        $sg = $this->subgroup('GERAL', 22);
        $this->product('COM SALDO', 100, 2, $sg);
        $this->product('ZERADO', 100, 0, $sg);

        $nomes = fn ($r) => collect($r->viewData('grupos'))
            ->flatMap(fn ($g) => array_column($g['produtos'], 'nome'))->sort()->values()->all();

        $padrao = $this->get(route('products-admin.export'))->assertOk();
        $this->assertSame(['COM SALDO', 'ZERADO'], $nomes($padrao));

        $comSaldo = $this->get(route('products-admin.export', ['estoque' => '1']))->assertOk();
        $this->assertSame(['COM SALDO'], $nomes($comSaldo));
        // O PDF recebe os mesmos filtros.
        $comSaldo->assertSee('name="estoque" value="1"', false);

        $zerados = $this->get(route('products-admin.export', ['estoque' => '0']))->assertOk();
        $this->assertSame(['ZERADO'], $nomes($zerados));
    }

    /**
     * Cada produto mostra o custo (só leitura) e o atacado num campo editável.
     */
    public function test_produto_mostra_custo_e_atacado_editavel(): void
    {
        $p = $this->product('BLUE', 885, 1, $this->subgroup('17 256GB LL', 40));
        $p->update(['average_price' => 812.5]);

        $r = $this->get(route('products-admin.export'))->assertOk();

        $this->assertSame(812.5, $r->viewData('grupos')[0]['produtos'][0]['custo']);
        $r->assertSee('class="pa-custo"', false)
            ->assertSee('812,50')
            ->assertSee('class="pa-atac"', false)
            ->assertSee('value="885,00"', false);
    }

    public function test_botao_exportar_abre_sem_filtro(): void
    {
        // O "com estoque" é só da grade: Exportar abre com tudo.
        $this->get('/products-admin')
            ->assertOk()
            ->assertSee('href="' . route('products-admin.export') . '"', false);
    }

    // ---- estoque (opção na tela) -----------------------------------------

    public function test_manda_o_estoque_de_cada_produto_pra_tela(): void
    {
        $sg = $this->subgroup('17 256GB LL', 30);
        $this->product('BLUE', 885, 138, $sg);

        $grupos = $this->get(route('products-admin.export'))->assertOk()->viewData('grupos');

        // A tela liga/desliga o estoque sem recarregar, então o número vem
        // sempre no payload.
        $this->assertSame(138.0, $grupos[0]['produtos'][0]['estoque']);
    }

    public function test_tela_mostra_a_quantidade_de_cada_produto(): void
    {
        $sg = $this->subgroup('17 256GB LL', 31);
        $this->product('BLUE', 885, 138, $sg);

        $this->get(route('products-admin.export'))
            ->assertOk()
            // quantidade inteira sai sem casas decimais na lista da esquerda
            ->assertSee('<em title="Estoque">138</em>', false);
    }

    // ---- modos da lista e ajuste de valor -----------------------------------

    public function test_tela_tem_os_quatro_modos_de_linha(): void
    {
        $sg = $this->subgroup('17 256GB LL', 32);
        $this->product('BLUE', 885, 10, $sg);

        $response = $this->get(route('products-admin.export'))->assertOk();

        // As quatro combinações de "o que vai em cada linha" têm nome na tela.
        foreach (['preco', 'produto', 'estoque', 'ambos'] as $modo) {
            $response->assertSee('data-modo="' . $modo . '"', false);
        }

        $response->assertSee('Somente produto')
            ->assertSee('Somente estoque')
            ->assertSee('Estoque e preço');

        // "Produto e preço" é o modo inicial.
        $response->assertSee('class="pa-chip pa-modo on"', false);
    }

    public function test_tela_tem_o_ajuste_de_valor_fixo_e_percentual(): void
    {
        $sg = $this->subgroup('17 256GB LL', 33);
        $this->product('BLUE', 885, 10, $sg);

        $this->get(route('products-admin.export'))
            ->assertOk()
            ->assertSee('Ajuste de valor')
            ->assertSee('id="paAjVal"', false)
            ->assertSee('data-ajuste="pct"', false)
            ->assertSee('data-ajuste="fixo"', false)
            // O atacado cru vai no campo editável: o ajuste é recalculado na
            // tela, sem recarregar e sem tocar no produto.
            ->assertSee('value="885,00"', false);
    }

    /**
     * O ajuste é só da lista: não existe endpoint, nem gravação, nem efeito no
     * produto — a tela recebe o preço de atacado puro e faz a conta no cliente.
     */
    public function test_ajuste_de_valor_nao_altera_o_produto(): void
    {
        $sg = $this->subgroup('17 256GB LL', 34);
        $p = $this->product('BLUE', 885, 10, $sg);

        $this->get(route('products-admin.export'))->assertOk();

        $this->assertSame(885.0, (float) $p->fresh()->wholesale_price);
    }

    // ---- seleção produto a produto ------------------------------------------

    public function test_cada_produto_tem_seu_proprio_checkbox_desmarcado(): void
    {
        $sg = $this->subgroup('17 256GB LL', 35);
        $this->product('BLUE', 885, 10, $sg);
        $this->product('BLACK', 815, 10, $sg);

        $response = $this->get(route('products-admin.export'))->assertOk();

        // Um checkbox por produto, indexado por subgrupo + posição...
        // ...todos desmarcados ao abrir a tela.
        $response->assertSee('data-g="0" data-i="0">', false)
            ->assertSee('data-g="0" data-i="1">', false)
            ->assertDontSee('data-i="0" checked', false)
            // ...e o do subgrupo continua lá, agora como pai dos filhos.
            ->assertSee('class="pa-sg-chk" data-i="0"', false);

        $html = $response->getContent();
        $this->assertSame(2, substr_count($html, 'class="pa-item-chk"'));
    }

    public function test_exige_o_modulo_products_view(): void
    {
        $role = Role::create(['name' => 'Sem Catálogo', 'is_admin' => false]);
        $user = User::factory()->create(['role_id' => $role->id]);

        $this->actingAs($user)->get(route('products-admin.export'))->assertForbidden();
    }
}
