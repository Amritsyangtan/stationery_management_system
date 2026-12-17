<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Model मा create / update / delete हुँदा audit_logs मा स्वतः record राख्छ।
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn (Model $m) => static::writeAudit($m, 'created', [], $m->getAttributes()));

        static::updated(function (Model $m) {
            $changes = $m->getChanges();
            unset($changes['updated_at']);
            if ($changes === []) {
                return;
            }
            $old = array_intersect_key($m->getOriginal(), $changes);
            static::writeAudit($m, 'updated', $old, $changes);
        });

        static::deleted(fn (Model $m) => static::writeAudit($m, 'deleted', $m->getOriginal(), []));
    }

    protected static function writeAudit(Model $m, string $event, array $old, array $new): void
    {
        $exclude = property_exists($m, 'auditExclude') ? $m->auditExclude : [];
        $strip = fn (array $a) => array_diff_key($a, array_flip($exclude));

        AuditLog::query()->create([
            'user_id' => auth()->id(),
            'event' => $event,
            'auditable_type' => $m->getMorphClass(),
            'auditable_id' => $m->getKey(),
            'old_values' => $strip($old) ?: null,
            'new_values' => $strip($new) ?: null,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
            'user_agent' => app()->runningInConsole() ? 'console' : substr((string) request()->userAgent(), 0, 250),
        ]);
    }

    /** विशेष कार्य (cancel, approve, override) को लागि हातैले log */
    public function logAction(string $event, ?string $reason = null, array $data = []): void
    {
        AuditLog::query()->create([
            'user_id' => auth()->id(),
            'event' => $event,
            'auditable_type' => $this->getMorphClass(),
            'auditable_id' => $this->getKey(),
            'new_values' => $data ?: null,
            'reason' => $reason,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
            'user_agent' => app()->runningInConsole() ? 'console' : substr((string) request()->userAgent(), 0, 250),
        ]);
    }
}
