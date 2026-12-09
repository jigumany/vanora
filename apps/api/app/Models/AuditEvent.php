<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $organisation_id
 * @property int|null $actor_id
 * @property string|null $actor_public_id
 * @property string $action
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property string|null $before
 * @property string|null $after
 * @property string|null $reason
 * @property string|null $correlation_id
 * @property Carbon $recorded_at
 */
class AuditEvent extends Model
{
    protected $table = 'audit_events';

    public $timestamps = false;

    protected $guarded = ['id'];
}
