<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\ErpClientContact;
use App\Services\Erp\ErpBiReportsService;
use App\Services\Erp\ErpSalesBiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * BI de vendas (/admin/bi). O ERP é trocado por um fake — os testes não tocam
 * a conexão `erp`.
 */
class BiTest extends TestCase
{
    use RefreshDatabase;

    protected function userWith(array $modules): User
    {
        $role = Role::create(['name' => 'BI '.implode(',', $modules), 'is_admin' => false]);
        $role->syncModules($modules);

        return User::factory()->create(['role_id' => $role->id]);
    }

    protected function fakeErp(): void
    {
        $this->app->instance(ErpSalesBiService::class, new class extends ErpSalesBiService {
            public array $asked = [];

            public function facts(\Carbon\CarbonImmutable $from, \Carbon\CarbonImmutable $to, bool $fresh = false): array
            {
                $this->asked = [$from->toDateString(), $to->toDateString()];

                return [
                    'from' => $from->toDateString(), 'to' => $to->toDateString(), 'generated_at' => now()->toIso8601String(),
                    'orders' => [[10, '2026-12-05', 'P', 1, 1, 7, 300.0]],
                    'items' => [[0, 55, 2.0, 300.0, 280.0]],
                    'dims' => ['vendedores' => [1 => 'ANA'], 'clientes' => [7 => 'CLIENTE'], 'produtos' => [55 => ['IPHONE', 2, 1]],
                        'marcas' => [2 => 'APPLE'], 'grupos' => [1 => 'GERAL'], 'lojas' => [1 => 'LOJA']],
                ];
            }
        });
    }

    public function test_sem_o_modulo_nao_entra(): void
    {
        $this->actingAs($this->userWith(['products.view']))
            ->get(route('admin.bi.index'))
            ->assertForbidden();
    }

    public function test_tela_abre_com_o_modulo(): void
    {
        $this->actingAs($this->userWith(['bi.view']))
            ->get(route('admin.bi.index'))
            ->assertOk()
            ->assertSee('BI de Vendas');
    }

    public function test_dados_trazem_o_periodo_anterior_e_escondem_custo_sem_permissao(): void
    {
        $this->fakeErp();

        $res = $this->actingAs($this->userWith(['bi.view']))
            ->getJson(route('admin.bi.data', ['from' => '2026-12-01', 'to' => '2026-12-10']))
            ->assertOk()
            ->assertJsonPath('period.from', '2026-12-01')
            ->assertJsonPath('prev.from', '2026-11-21')
            ->assertJsonPath('prev.to', '2026-11-30');

        // custo (índice 4) some para quem não tem bi.margin.view
        $this->assertNull($res->json('items.0.4'));
        $this->assertSame(['2026-11-21', '2026-12-10'], app(ErpSalesBiService::class)->asked);
    }

    public function test_custo_aparece_com_permissao_de_margem(): void
    {
        $this->fakeErp();

        $this->actingAs($this->userWith(['bi.view', 'bi.margin.view']))
            ->getJson(route('admin.bi.data', ['from' => '2026-12-01', 'to' => '2026-12-10']))
            ->assertOk()
            ->assertJsonPath('items.0.4', 280);
    }

    public function test_periodo_invertido_e_recusado(): void
    {
        $this->actingAs($this->userWith(['bi.view']))
            ->getJson(route('admin.bi.data', ['from' => '2026-12-10', 'to' => '2026-12-01']))
            ->assertStatus(422);
    }

    public function test_exporta_xlsx(): void
    {
        $res = $this->actingAs($this->userWith(['bi.view']))
            ->postJson(route('admin.bi.export'), [
                'title' => 'Faturamento por Vendedor',
                'headers' => ['Vendedor', 'Faturamento'],
                'rows' => [['ANA', 300], ['TOTAL', 300]],
                'money' => [1],
            ])
            ->assertOk();

        $this->assertStringContainsString('.xlsx', $res->headers->get('content-disposition'));
        $this->assertStringStartsWith('PK', $res->streamedContent()); // zip = xlsx
    }

    protected function fakeReports(): void
    {
        $this->app->instance(ErpBiReportsService::class, new class extends ErpBiReportsService {
            public function clientes(bool $fresh = false): array
            {
                return ['rows' => [[7, 'CLIENTE', '2026-01-01', '2026-10-01', 4, 1000.0, 1, 250.0]], 'vendedores' => [1 => 'ANA'], 'generated_at' => now()->toIso8601String()];
            }

            public function receber(bool $fresh = false): array
            {
                return ['rows' => [['10/1', 7, 10, '2026-10-01', '2026-10-05', 250.0, 250.0, 1]], 'clientes' => [7 => 'CLIENTE'], 'vendedores' => [1 => 'ANA'], 'generated_at' => now()->toIso8601String()];
            }

            public function estoque(bool $fresh = false): array
            {
                return ['rows' => [[55, 'IPHONE', 2, 1, 3.0, (object) [1 => 3.0], 900.0, '2026-09-01', 0, 1, null]], 'marcas' => [], 'grupos' => [], 'lojas' => [], 'generated_at' => now()->toIso8601String()];
            }
        });
    }

    public function test_telefone_e_gravado_normalizado_e_volta_na_lista_de_clientes(): void
    {
        $this->fakeReports();
        $user = $this->userWith(['bi.view']);

        $this->actingAs($user)
            ->patchJson(route('admin.bi.clientes.telefone', 7), ['phone' => '+595 (991) 123-456'])
            ->assertOk()
            ->assertJsonPath('phone', '+595991123456');

        $this->assertDatabaseHas('erp_client_contacts', ['erp_code' => 7, 'phone' => '+595991123456', 'updated_by' => $user->id]);

        $this->actingAs($user)->getJson(route('admin.bi.clientes'))
            ->assertOk()
            ->assertJsonPath('phones.7', '+595991123456')
            // saldo devedor (índice 7) escondido sem bi.financeiro.view
            ->assertJsonPath('rows.0.7', null);
    }

    public function test_telefone_vazio_apaga_e_invalido_e_recusado(): void
    {
        $user = $this->userWith(['bi.view']);
        ErpClientContact::create(['erp_code' => 7, 'phone' => '+595991123456']);

        $this->actingAs($user)->patchJson(route('admin.bi.clientes.telefone', 7), ['phone' => '123'])->assertStatus(422);
        $this->actingAs($user)->patchJson(route('admin.bi.clientes.telefone', 7), ['phone' => 'abc'])->assertStatus(422);

        $this->actingAs($user)->patchJson(route('admin.bi.clientes.telefone', 7), ['phone' => ''])
            ->assertOk()->assertJsonPath('phone', null);
        $this->assertDatabaseMissing('erp_client_contacts', ['erp_code' => 7]);
    }

    public function test_a_receber_exige_modulo_financeiro(): void
    {
        $this->fakeReports();

        $this->actingAs($this->userWith(['bi.view']))->getJson(route('admin.bi.receber'))->assertForbidden();

        $this->actingAs($this->userWith(['bi.view', 'bi.financeiro.view']))->getJson(route('admin.bi.receber'))
            ->assertOk()->assertJsonPath('rows.0.6', 250);
    }

    public function test_estoque_esconde_custo_sem_permissao_de_margem(): void
    {
        $this->fakeReports();

        $this->actingAs($this->userWith(['bi.view']))->getJson(route('admin.bi.estoque'))
            ->assertOk()->assertJsonPath('rows.0.6', null);
        $this->actingAs($this->userWith(['bi.view', 'bi.margin.view']))->getJson(route('admin.bi.estoque'))
            ->assertOk()->assertJsonPath('rows.0.6', 900);
    }

    public function test_aba_a_receber_so_aparece_com_o_modulo(): void
    {
        $this->actingAs($this->userWith(['bi.view']))->get(route('admin.bi.index'))
            ->assertOk()->assertDontSee('data-tab="receber"', false);
        $this->actingAs($this->userWith(['bi.view', 'bi.financeiro.view']))->get(route('admin.bi.index'))
            ->assertOk()->assertSee('data-tab="receber"', false);
    }

    public function test_chat_fica_escondido_enquanto_desligado(): void
    {
        config(['services.openai.bi_chat_enabled' => false]);
        $user = $this->userWith(['bi.view', 'bi.chat']);

        $this->actingAs($user)->get(route('admin.bi.index'))->assertOk()->assertDontSee('Perguntar ao BI');
        $this->actingAs($user)->postJson(route('admin.bi.chat'), ['question' => 'oi'])->assertNotFound();
    }

    public function test_chat_exige_o_modulo(): void
    {
        config(['services.openai.bi_chat_enabled' => true]);
        $this->actingAs($this->userWith(['bi.view']))->get(route('admin.bi.index'))
            ->assertOk()->assertDontSee('Perguntar ao BI');
        $this->actingAs($this->userWith(['bi.view']))->postJson(route('admin.bi.chat'), ['question' => 'oi'])
            ->assertForbidden();
        $this->actingAs($this->userWith(['bi.view', 'bi.chat']))->get(route('admin.bi.index'))
            ->assertOk()->assertSee('Perguntar ao BI');
    }

    public function test_chat_manda_o_resumo_do_erp_e_devolve_a_resposta(): void
    {
        $this->fakeErp();
        $this->fakeReports();
        config(['services.openai.bi_chat_enabled' => true, 'services.openai.key' => 'sk-test', 'services.openai.bi_model' => 'modelo-bi']);
        \Illuminate\Support\Facades\Http::fake([
            'api.openai.com/*' => \Illuminate\Support\Facades\Http::response(['choices' => [['message' => ['content' => '## Meta de 1M']]], 'usage' => ['total_tokens' => 10]]),
        ]);

        $this->actingAs($this->userWith(['bi.view', 'bi.chat']))
            ->postJson(route('admin.bi.chat'), [
                'question' => 'Quero faturar 1M mês que vem',
                'history' => [['role' => 'user', 'content' => 'oi'], ['role' => 'assistant', 'content' => 'olá']],
            ])
            ->assertOk()
            ->assertJsonPath('answer', '## Meta de 1M');

        \Illuminate\Support\Facades\Http::assertSent(function ($req) {
            $msgs = $req['messages'];
            $dados = $msgs[1]['content'];

            return $req['model'] === 'modelo-bi'
                && str_contains($dados, 'IPHONE') && str_contains($dados, 'ANA')
                && ! str_contains($dados, 'margem_pct') && ! str_contains($dados, 'valor_custo')
                && $msgs[2]['content'] === 'oi' && $msgs[3]['role'] === 'assistant'
                && end($msgs)['content'] === 'Quero faturar 1M mês que vem';
        });
    }

    public function test_chat_inclui_margem_com_permissao(): void
    {
        $this->fakeErp();
        $this->fakeReports();
        config(['services.openai.bi_chat_enabled' => true, 'services.openai.key' => 'sk-test']);
        \Illuminate\Support\Facades\Http::fake(['api.openai.com/*' => \Illuminate\Support\Facades\Http::response(['choices' => [['message' => ['content' => 'ok']]]])]);

        $this->actingAs($this->userWith(['bi.view', 'bi.chat', 'bi.margin.view']))
            ->postJson(route('admin.bi.chat'), ['question' => 'margem?'])
            ->assertOk();

        \Illuminate\Support\Facades\Http::assertSent(fn ($req) => str_contains($req['messages'][1]['content'], 'margem_pct'));
    }
}
