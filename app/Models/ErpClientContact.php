<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Telefone de um cliente do ERP (CLIENTE_CLI.CODCLI), usado no BI para o
 * link de WhatsApp dos clientes sumidos.
 */
class ErpClientContact extends Model
{
    protected $fillable = ['erp_code', 'phone', 'updated_by'];

    protected $casts = ['erp_code' => 'integer'];
}
