<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Trilha das exclusões em Feedbacks: quem excluiu, quando, o quê e quantos feedbacks e respostas foram afetados.
 * A exclusão é lógica (deleted_at); o suporte recupera pelo id registrado aqui.
 * Também registra a gravação: envio, visualização do texto original e exclusão (nunca o conteúdo).
 */
class FeedbackAuditLog extends Model
{
    use BelongsToTenant;

    public const ACTION_SESSION_DELETED = 'session_deleted';

    public const ACTION_TEMPLATE_DELETED = 'template_deleted';

    public const ACTION_TEMPLATE_VERSION_CREATED = 'template_version_created';

    public const ACTION_TEMPLATE_ARCHIVED = 'template_archived';

    public const ACTION_TEMPLATE_UNARCHIVED = 'template_unarchived';

    public const ACTION_SESSION_VERSION_UPDATED = 'session_version_updated';

    public const ACTION_SESSION_REOPENED = 'session_reopened';

    public const ACTION_RECORDING_UPLOADED = 'recording_uploaded';

    public const ACTION_RECORDING_ORIGINAL_VIEWED = 'recording_original_viewed';

    public const ACTION_RECORDING_DELETED = 'recording_deleted';

    public const ACTION_RECORDING_SPEAKERS_MAPPED = 'recording_speakers_mapped';

    public const ACTION_RECORDING_PROCESSING_REQUESTED = 'recording_processing_requested';

    public const ACTION_RECORDING_CLEAN_EDITED = 'recording_clean_edited';

    public const ACTION_RECORDING_REPORT_GENERATED = 'recording_report_generated';

    public const ACTION_RECORDING_SAMPLES_VIEWED = 'recording_samples_viewed';

    /** Volta de etapa na barra «Gravação» (details: from, to). */
    public const ACTION_RECORDING_STEP_REVERTED = 'recording_step_reverted';

    public const ACTION_EMPLOYEES_MERGED = 'employees_merged';

    public const ACTION_EVOLUTION_REQUESTED = 'evolution_requested';

    public const SUBJECT_EMPLOYEE = 'company_employee';

    public const SUBJECT_SESSION = 'feedback_session';

    public const SUBJECT_RECORDING = 'feedback_recording';

    public const SUBJECT_TEMPLATE = 'feedback_template';

    protected $fillable = [
        'company_id',
        'user_id',
        'action',
        'subject_type',
        'subject_id',
        'subject_label',
        'sessions_count',
        'answers_count',
        'details',
    ];

    protected function casts(): array
    {
        return [
            'sessions_count' => 'integer',
            'answers_count' => 'integer',
            'details' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
