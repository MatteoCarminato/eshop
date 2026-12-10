<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Checkbox "Site" da grade /products-admin: liga/desliga o produto na loja
 * Orbita e no ComprasPY (feed XML + API de importação) de uma vez. Entra como
 * mais uma condição da regra de vendável (active + web_price > 0 +
 * store_stock > 0), não no lugar dela.
 *
 * Padrão `true` pra produto novo do sync continuar entrando sozinho como
 * antes. Na criação, os que hoje NÃO estão no site (inativos ou sem Preço
 * Web) nascem desmarcados; os sem estoque ficam marcados, porque saem do site
 * só enquanto estão zerados e voltam quando o saldo volta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('show_on_site')->default(true)->after('active');
        });

        DB::table('products')
            ->where(fn ($q) => $q
                ->where('active', false)
                ->orWhereNull('web_price')
                ->orWhere('web_price', '<=', 0))
            ->update(['show_on_site' => false]);
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('show_on_site');
        });
    }
};
