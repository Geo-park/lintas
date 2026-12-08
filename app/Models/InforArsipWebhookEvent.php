<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InforArsipWebhookEvent extends Model
{
    protected $table = 'infor_arsip_webhook_events';

    protected $fillable = [
        'event_id',
        'event_type',
        'payload_sha256',
        'processing_status',
        'surat_persetujuan_id',
        'source_document_id',
        'approval_ref',
        'idempotency_key',
        'infor_arsip_doc_id',
        'response_status_code',
        'failure_message',
        'attempt_count',
        'conflict_count',
        'received_at',
        'processed_at',
        'last_conflict_at',
    ];

    protected $casts = [
        'attempt_count' => 'integer',
        'conflict_count' => 'integer',
        'response_status_code' => 'integer',
        'received_at' => 'datetime',
        'processed_at' => 'datetime',
        'last_conflict_at' => 'datetime',
    ];

    public function suratPersetujuan()
    {
        return $this->belongsTo(SuratPersetujuan::class, 'surat_persetujuan_id');
    }
}
