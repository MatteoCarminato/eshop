<?php

namespace App\Http\Controllers;

use App\Models\ErpClientContact;
use App\Services\Erp\ErpBiChatService;
use App\Services\Erp\ErpBiReportsService;
use App\Services\Erp\ErpSalesBiService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * BI de vendas — lê o ERP Consoft (ver ErpSalesBiService).
 */
class BiController extends Controller
{
    public function index(): View
    {
        return view('admin.bi.index', [
            'canSeeMargin' => auth()->user()->hasModule('bi.margin.view'),
            'canSeeFinance' => auth()->user()->hasModule('bi.financeiro.view'),
            'canChat' => config('services.openai.bi_chat_enabled') && auth()->user()->hasModule('bi.chat'),
        ]);
    }

    /** Clientes com histórico de compra + telefone guardado no eshop. */
    public function clientes(Request $request, ErpBiReportsService $reports): JsonResponse
    {
        return $this->erpJson(function () use ($request, $reports) {
            $data = $reports->clientes($request->boolean('fresh'));
            $data['phones'] = Schema::hasTable('erp_client_contacts')
                ? ErpClientContact::pluck('phone', 'erp_code')
                : [];
            if (! $request->user()->hasModule('bi.financeiro.view')) {
                $data['rows'] = array_map(fn ($r) => array_replace($r, [7 => null]), $data['rows']);
            }

            return $data;
        });
    }

    /** Grava (ou apaga, com telefone vazio) o WhatsApp de um cliente do ERP. */
    public function telefone(Request $request, int $erpCode): JsonResponse
    {
        $dados = $request->validate([
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[\d\s()+\-.]*$/'],
        ]);

        if (! Schema::hasTable('erp_client_contacts')) {
            return response()->json(['message' => 'Falta rodar as migrations (php artisan migrate) para guardar telefones.'], 503);
        }

        $digits = preg_replace('/\D/', '', (string) ($dados['phone'] ?? ''));

        if ($digits === '') {
            ErpClientContact::where('erp_code', $erpCode)->delete();

            return response()->json(['phone' => null]);
        }

        if (strlen($digits) < 8 || strlen($digits) > 15) {
            return response()->json(['message' => 'Telefone inválido: use DDI + DDD + número (ex.: 595 991 123456).'], 422);
        }

        $contact = ErpClientContact::updateOrCreate(
            ['erp_code' => $erpCode],
            ['phone' => '+'.$digits, 'updated_by' => $request->user()->id],
        );

        return response()->json(['phone' => $contact->phone]);
    }

    /** Contas a receber em aberto. */
    public function receber(Request $request, ErpBiReportsService $reports): JsonResponse
    {
        return $this->erpJson(function () use ($request, $reports) {
            $data = $reports->receber($request->boolean('fresh'));
            $data['phones'] = Schema::hasTable('erp_client_contacts')
                ? ErpClientContact::pluck('phone', 'erp_code')
                : [];

            return $data;
        });
    }

    /** Produtos com estoque, última venda e giro. */
    public function estoque(Request $request, ErpBiReportsService $reports): JsonResponse
    {
        return $this->erpJson(function () use ($request, $reports) {
            $data = $reports->estoque($request->boolean('fresh'));
            if (! $request->user()->hasModule('bi.margin.view')) {
                $data['rows'] = array_map(fn ($r) => array_replace($r, [6 => null]), $data['rows']);
            }

            return $data;
        });
    }

    /** "Perguntar ao BI": pergunta em texto livre, respondida pela IA com o resumo do ERP. */
    public function chat(Request $request, ErpBiChatService $chat): JsonResponse
    {
        abort_unless(config('services.openai.bi_chat_enabled'), 404);

        $dados = $request->validate([
            'question' => ['required', 'string', 'max:2000'],
            'history' => ['sometimes', 'array', 'max:40'],
            'history.*.role' => ['required', 'in:user,assistant'],
            'history.*.content' => ['required', 'string', 'max:20000'],
        ]);

        if (! config('services.openai.key')) {
            return response()->json(['message' => 'A chave da OpenAI (OPENAI_API_KEY) não está configurada.'], 503);
        }

        try {
            return response()->json($chat->ask(
                $dados['question'],
                $dados['history'] ?? [],
                $request->user()->hasModule('bi.margin.view'),
            ));
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Não consegui responder agora (ERP ou IA fora do ar). Tente de novo em instantes.'], 503);
        }
    }

    protected function erpJson(\Closure $fn): JsonResponse
    {
        try {
            return response()->json($fn());
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Não foi possível ler o ERP agora. Tente de novo em instantes.'], 503);
        }
    }

    /**
     * Fatos do período pedido MAIS o período anterior de mesmo tamanho (para a
     * comparação ▲▼ dos cartões), numa leitura só.
     */
    public function data(Request $request, ErpSalesBiService $bi): JsonResponse
    {
        $dados = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'fresh' => ['sometimes', 'boolean'],
        ]);

        $from = CarbonImmutable::parse($dados['from'])->startOfDay();
        $to = CarbonImmutable::parse($dados['to'])->startOfDay();

        if ($from->diffInDays($to) > 366 * 5) {
            return response()->json(['message' => 'Período máximo: 5 anos.'], 422);
        }

        $days = (int) $from->diffInDays($to) + 1;
        $prevFrom = $from->subDays($days);

        try {
            $facts = $bi->facts($prevFrom, $to, (bool) ($dados['fresh'] ?? false));
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Não foi possível ler o ERP agora. Tente de novo em instantes.'], 503);
        }

        $facts['period'] = ['from' => $from->toDateString(), 'to' => $to->toDateString()];
        $facts['prev'] = ['from' => $prevFrom->toDateString(), 'to' => $from->subDay()->toDateString()];

        // Custo/margem só para quem tem o módulo.
        if (! $request->user()->hasModule('bi.margin.view')) {
            $facts['items'] = array_map(fn ($i) => [$i[0], $i[1], $i[2], $i[3], null], $facts['items']);
        }

        return response()->json($facts);
    }

    /**
     * Exporta para .xlsx a tabela que está na tela (pivô, ranking ou pedidos).
     * A tela manda os valores já calculados; aqui só se monta a planilha.
     */
    public function export(Request $request): StreamedResponse
    {
        $dados = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'headers' => ['required', 'array', 'min:1', 'max:200'],
            'headers.*' => ['nullable', 'string', 'max:120'],
            'rows' => ['present', 'array', 'max:20000'],
            'rows.*' => ['array'],
            'money' => ['sometimes', 'array'],
            'money.*' => ['integer'],
        ]);

        $sheet = (new Spreadsheet)->getActiveSheet();
        $sheet->setTitle(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $dados['title']), 0, 31));

        $sheet->fromArray($dados['headers'], null, 'A1');
        $rows = array_map(
            fn ($r) => array_map(fn ($v) => is_array($v) ? null : $v, array_values($r)),
            $dados['rows']
        );
        if ($rows) {
            $sheet->fromArray($rows, null, 'A2', true);
        }

        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($dados['headers']));
        $lastRow = max(1, count($rows) + 1);

        $head = $sheet->getStyle("A1:{$lastCol}1");
        $head->getFont()->setBold(true);
        $head->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EAF2FC');

        foreach ($dados['money'] ?? [] as $col) {
            $l = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col + 1);
            $sheet->getStyle("{$l}2:{$l}{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.00');
        }

        foreach (range(1, count($dados['headers'])) as $i) {
            $sheet->getColumnDimensionByColumn($i)->setAutoSize(true);
        }
        $sheet->setAutoFilter("A1:{$lastCol}{$lastRow}");
        $sheet->freezePane('B2');

        $file = 'bi-'.\Illuminate\Support\Str::slug($dados['title']).'-'.now()->format('Ymd-His').'.xlsx';

        return response()->streamDownload(function () use ($sheet) {
            (new Xlsx($sheet->getParent()))->save('php://output');
        }, $file, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
