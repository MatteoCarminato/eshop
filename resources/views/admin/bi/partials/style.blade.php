<style>
/* BI de Vendas — mesmo tema da grade de preços (.pa), escopado em .bi */
.bi{
  --bi-canvas:#eef1f5; --bi-panel:#fff; --bi-panel2:#f7f9fb;
  --bi-ink:#0f141a; --bi-ink2:#39434e; --bi-muted:#737e8a;
  --bi-line:#e0e5ec; --bi-line2:#eef1f5;
  --bi-accent:#1257a8; --bi-accent2:#2b7de0; --bi-accent-w:#eaf2fc; --bi-accent-b:#c9ddf6;
  --bi-red:#a11f26; --bi-red-w:#fdedee; --bi-green:#186b3c; --bi-green-w:#e9f5ee; --bi-amber:#8a5209;
  --bi-r:8px; --bi-sh:0 1px 2px rgba(14,22,34,.05),0 0 0 1px rgba(14,22,34,.03);
  background:var(--bi-canvas);color:var(--bi-ink);font-size:12px;line-height:1.4;
  font-variant-numeric:tabular-nums;border-radius:var(--bi-r);border:1px solid var(--bi-line);overflow:hidden;
}
.bi *{box-sizing:border-box}
.bi-muted{color:var(--bi-muted)}
.bi-head{background:var(--bi-panel);border-bottom:1px solid var(--bi-line);padding:10px 14px}
.bi-crumb{color:var(--bi-muted);display:flex;gap:6px;margin-bottom:4px;font-size:11px}
.bi-crumb a{color:var(--bi-muted);text-decoration:none}.bi-crumb a:hover{color:var(--bi-accent)}
.bi-crumb b{color:var(--bi-ink)}
.bi-title{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.bi-title h1{margin:0;font-size:17px;font-weight:700;letter-spacing:-.02em}
.bi-sub{color:var(--bi-muted)}
.bi-period{display:flex;align-items:center;gap:6px;margin-left:auto;flex-wrap:wrap}
.bi-presets,.bi-seg{display:inline-flex;border:1px solid var(--bi-line);border-radius:7px;overflow:hidden;background:#fff}
.bi-presets button,.bi-seg button{border:0;background:none;padding:4px 9px;font-size:11.5px;color:var(--bi-ink2);cursor:pointer;border-right:1px solid var(--bi-line)}
.bi-presets button:last-child,.bi-seg button:last-child{border-right:0}
.bi-presets button:hover,.bi-seg button:hover{background:var(--bi-accent-w)}
.bi-presets button.on,.bi-seg button.on{background:var(--bi-accent);color:#fff}
.bi-seg.sm button{padding:2px 7px;font-size:11px}
.bi-in{border:1px solid var(--bi-line);border-radius:6px;padding:4px 7px;font-size:12px;background:#fff;color:var(--bi-ink);min-width:0}
.bi-in:focus{outline:0;border-color:var(--bi-accent2);box-shadow:0 0 0 3px rgba(18,87,168,.14)}
.bi-btn{border:1px solid var(--bi-accent);background:var(--bi-accent);color:#fff;border-radius:6px;padding:4px 10px;font-size:12px;font-weight:600;cursor:pointer;white-space:nowrap}
.bi-btn:hover{background:#0e4a90}
.bi-btn.ghost{background:#fff;color:var(--bi-accent);border-color:var(--bi-accent-b)}
.bi-btn.ghost:hover{background:var(--bi-accent-w)}
.bi-btn:disabled{opacity:.55;cursor:wait}
.bi-status{margin-top:4px;font-size:11px;color:var(--bi-muted);min-height:15px}
.bi-status.err{color:var(--bi-red);font-weight:600}

.bi-filters{display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;padding:9px 14px;background:var(--bi-panel2);border-bottom:1px solid var(--bi-line)}
.bi-filters label{display:flex;flex-direction:column;gap:2px;font-size:10.5px;color:var(--bi-muted);font-weight:600;text-transform:uppercase;letter-spacing:.03em}
.bi-filters label .bi-in{text-transform:none;font-weight:400;letter-spacing:0;min-width:130px}
.bi-filters label.grow{flex:1 1 180px}.bi-filters label.grow .bi-in{width:100%}
.bi-filters .bi-in.active{border-color:var(--bi-accent);background:var(--bi-accent-w);font-weight:600}

.bi-body{padding:12px 14px;display:flex;flex-direction:column;gap:12px}
.bi-kpis{display:grid;grid-template-columns:repeat(auto-fill,minmax(165px,1fr));gap:10px}
.bi-kpi{background:var(--bi-panel);border-radius:var(--bi-r);box-shadow:var(--bi-sh);padding:10px 12px;border-top:3px solid var(--bi-accent-b)}
.bi-kpi.main{border-top-color:var(--bi-accent)}
.bi-kpi .l{font-size:10.5px;color:var(--bi-muted);text-transform:uppercase;letter-spacing:.04em;font-weight:600}
.bi-kpi .v{font-size:20px;font-weight:700;letter-spacing:-.02em;margin:2px 0 1px;white-space:nowrap}
.bi-kpi .d{font-size:11px;color:var(--bi-muted)}
.bi-kpi .d b.up{color:var(--bi-green)}.bi-kpi .d b.down{color:var(--bi-red)}

.bi-card{background:var(--bi-panel);border-radius:var(--bi-r);box-shadow:var(--bi-sh);overflow:hidden}
.bi-card-h{display:flex;align-items:center;gap:10px;padding:9px 12px;border-bottom:1px solid var(--bi-line2)}
.bi-card-h.wrap{flex-wrap:wrap}
.bi-card-h h2{margin:0;font-size:13px;font-weight:700}
.bi-card-h label{display:flex;align-items:center;gap:5px;font-size:11px;color:var(--bi-muted);font-weight:600}
.bi-link{margin-left:auto;font-size:11px;color:var(--bi-accent);text-decoration:none;white-space:nowrap}
.bi-seg + .bi-link{margin-left:8px}
.bi-chart{height:260px;padding:8px 12px}
.bi-hint{font-size:11px;color:var(--bi-muted);padding:5px 12px}

.bi-ranks{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:12px}
.bi-rank-body{padding:4px 0}
.bi-rk{display:grid;grid-template-columns:22px 1fr auto;gap:2px 8px;align-items:center;padding:4px 12px;cursor:pointer}
.bi-rk:hover{background:var(--bi-accent-w)}
.bi-rk .n{color:var(--bi-muted);font-weight:700;text-align:right}
.bi-rk .t{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-weight:600}
.bi-rk .v{font-weight:700;text-align:right;white-space:nowrap}
.bi-rk .bar{grid-column:2/4;height:4px;background:var(--bi-line2);border-radius:3px;overflow:hidden}
.bi-rk .bar i{display:block;height:100%;background:var(--bi-accent2);border-radius:3px}
.bi-rk .s{color:var(--bi-muted);font-weight:400;font-size:10.5px;margin-left:4px}
.bi-empty{padding:16px 12px;color:var(--bi-muted);text-align:center}

.bi-pivot-wrap{overflow:auto;max-height:560px;border-top:1px solid var(--bi-line2)}
.bi-table{width:100%;border-collapse:separate;border-spacing:0;font-size:12px}
.bi-table th,.bi-table td{padding:5px 9px;border-bottom:1px solid var(--bi-line2);white-space:nowrap}
.bi-table thead th{position:sticky;top:0;background:var(--bi-panel2);z-index:2;font-size:10.5px;text-transform:uppercase;letter-spacing:.03em;color:var(--bi-ink2);cursor:pointer;user-select:none;border-bottom:1px solid var(--bi-line);text-align:right}
.bi-table thead th:first-child,.bi-table td:first-child{text-align:left;position:sticky;left:0;background:inherit;z-index:1}
.bi-table thead th:first-child{z-index:3;background:var(--bi-panel2)}
.bi-table tbody tr{background:#fff}
.bi-table tbody tr:nth-child(even){background:#fbfcfd}
.bi-table tbody tr:hover{background:var(--bi-accent-w)}
.bi-table td{text-align:right}
.bi-table td.lbl{font-weight:600;color:var(--bi-accent);cursor:pointer;max-width:340px;overflow:hidden;text-overflow:ellipsis}
.bi-table td.lbl:hover{text-decoration:underline}
.bi-table td.cell{cursor:pointer}.bi-table td.cell:hover{outline:1px solid var(--bi-accent-b)}
.bi-table td.zero{color:#c3cad3}
.bi-table td.neg{color:var(--bi-red)}
.bi-table th.sorted::after{content:' ▾'}.bi-table th.sorted.asc::after{content:' ▴'}
.bi-table tr.tot td,.bi-table tfoot td{position:sticky;bottom:0;background:var(--bi-panel2);font-weight:700;border-top:1px solid var(--bi-line);z-index:1}
.bi-table tfoot td:first-child{background:var(--bi-panel2)}
.bi-table td.totc{font-weight:700;background:rgba(18,87,168,.03)}
.bi-table .tag{display:inline-block;padding:0 6px;border-radius:9px;font-size:10.5px;font-weight:700}
.bi-table .tag.P{background:var(--bi-accent-w);color:var(--bi-accent)}
.bi-table .tag.V{background:var(--bi-green-w);color:var(--bi-green)}
.bi-table .tag.A{background:var(--bi-red-w);color:var(--bi-red)}
.bi-table tr.order{cursor:pointer}
.bi-table tr.items td{background:#f7f9fb;padding:0}
.bi-table tr.items table{margin:0;font-size:11.5px}
.bi-table tr.items table td{background:transparent;border-bottom:1px dashed var(--bi-line2)}
.bi-foot{font-size:11px;color:var(--bi-muted);padding:0 2px 4px}
.bi-modal{border:0}
.bi-modal .modal-header{background:#fff;align-items:flex-start}
.bi-loading{opacity:.55;pointer-events:none;transition:opacity .15s}

/* abas */
.bi-tabs{display:flex;gap:2px;margin:8px -14px -10px;padding:0 10px;border-top:1px solid var(--bi-line2)}
.bi-tabs button{border:0;background:none;padding:8px 12px;font-size:12.5px;font-weight:600;color:var(--bi-muted);border-bottom:2px solid transparent;cursor:pointer}
.bi-tabs button:hover{color:var(--bi-ink)}
.bi-tabs button.on{color:var(--bi-accent);border-bottom-color:var(--bi-accent)}
/* período e filtros só valem para Vendas e Produtos */
.bi[data-tab=clientes] .bi-presets,.bi[data-tab=clientes] #biFrom,.bi[data-tab=clientes] #biTo,.bi[data-tab=clientes] .bi-period>.bi-muted,
.bi[data-tab=receber] .bi-presets,.bi[data-tab=receber] #biFrom,.bi[data-tab=receber] #biTo,.bi[data-tab=receber] .bi-period>.bi-muted,
.bi[data-tab=clientes] .bi-filters,.bi[data-tab=receber] .bi-filters{display:none}
.bi-chips{display:flex;gap:8px;flex-wrap:wrap;padding:8px 12px 2px}
.bi-chip{background:var(--bi-panel2);border:1px solid var(--bi-line);border-radius:7px;padding:4px 9px}
.bi-chip b{font-size:13px}
.bi-cls{display:inline-block;width:20px;text-align:center;border-radius:5px;font-weight:800;color:#fff}
.bi-cls.A{background:#186b3c}.bi-cls.B{background:#c28a1d}.bi-cls.C{background:#9aa6b2}
.bi-table td.late{color:var(--bi-red);font-weight:700}
.bi-table td.warn{color:var(--bi-amber);font-weight:700}
.bi-table td.txt{text-align:left}
.bi-phone{display:flex;gap:4px;align-items:center;justify-content:flex-end}
.bi-phone input{width:140px;font-size:11.5px;padding:2px 6px}
.bi-phone input.ok{border-color:#9fd3b2;background:var(--bi-green-w)}
.bi-phone input.err{border-color:var(--bi-red);background:var(--bi-red-w)}
.bi-wa{border:0;background:#25d366;color:#fff;border-radius:5px;padding:2px 7px;font-size:12px;cursor:pointer;text-decoration:none;line-height:1.5}
.bi-wa:hover{background:#1ebe5b;color:#fff}
.bi-wa.off{background:var(--bi-line);pointer-events:none}
.bi-msg{padding:4px 12px 8px}
.bi-msg summary{cursor:pointer;color:var(--bi-accent);font-weight:600;font-size:11.5px}
.bi-msg textarea{width:100%;margin-top:6px;resize:vertical}
.bi-kpi.red{border-top-color:var(--bi-red)}.bi-kpi.red .v{color:var(--bi-red)}
</style>
