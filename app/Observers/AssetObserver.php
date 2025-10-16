<?php

namespace App\Observers;

use App\Models\Asset;
use App\Models\User;
use App\Models\Location;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Auth;

class AssetObserver
{
    public function updated(Asset $asset): void
    {
        try {
            if (! $asset->wasChanged('status_id')) return;

            $new = (int) $asset->status_id;
            if ($new !== 6) return; // only on move to Repair

            // load useful bits
            $asset->loadMissing(['model', 'location']);

        if (array_key_exists('checkout_counter', $attributes) && array_key_exists('checkout_counter', $attributesOriginal)){
            $same_checkout_counter = (($attributes['checkout_counter'] == $attributesOriginal['checkout_counter']));
        }

        if (array_key_exists('checkin_counter', $attributes)  && array_key_exists('checkin_counter', $attributesOriginal)){
            $same_checkin_counter = (($attributes['checkin_counter'] == $attributesOriginal['checkin_counter']));
        }

        // If the asset isn't being checked out or audited, log the update.
        // (Those other actions already create log entries.)
	    if (($attributes['assigned_to'] == $attributesOriginal['assigned_to'])
	    && ($same_checkout_counter) && ($same_checkin_counter)
            && ((isset( $attributes['next_audit_date']) ? $attributes['next_audit_date'] : null) == (isset($attributesOriginal['next_audit_date']) ? $attributesOriginal['next_audit_date']: null))
            && ($attributes['last_checkout'] == $attributesOriginal['last_checkout']) && (!$restoring_or_deleting))
        {
            $changed = [];

            foreach ($asset->getRawOriginal() as $key => $value) {
                if ((array_key_exists($key, $asset->getAttributes())) && ($asset->getRawOriginal()[$key] != $asset->getAttributes()[$key])) {
                    $changed[$key]['old'] = $asset->getRawOriginal()[$key];
                    $changed[$key]['new'] = $asset->getAttributes()[$key];
                }
            } elseif ($asset->assigned_type === Location::class) {
                $loc = $asset->location ?: Location::withTrashed()->find($asset->assigned_to);
                $assignedDisplay = $loc?->name ?? "Location #{$asset->assigned_to}";
            } elseif (! empty($asset->assigned_to)) {
                $assignedDisplay = "{$asset->assigned_type} #{$asset->assigned_to}";
            }

            // ----- Current (actual) location name -----
            $currentLoc = $asset->location ?: Location::withTrashed()->find($asset->location_id);
            $currentLocationName = $currentLoc?->name
                ?? (is_numeric($asset->location_id) ? (DB::table('locations')->where('id', $asset->location_id)->value('name') ?? (string)$asset->location_id) : '—');

            // ----- Main/default (RTD) location name (robust) -----
            $mainLocationName = '—';
            if (!empty($asset->rtd_location_id)) {
                $mainLocationName =
                    Location::withTrashed()->find($asset->rtd_location_id)?->name
                    ?? DB::table('locations')->where('id', $asset->rtd_location_id)->value('name')
                    ?? (string) $asset->rtd_location_id;
            }

            // ----- Prefer the fresh request note (check-in form) -----
            $incomingNote = null;
            try {
                $incomingNote = trim((string) request()->input('note', ''));
                if ($incomingNote === '') $incomingNote = null;
            } catch (\Throwable $e) {
                $incomingNote = null;
            }

            // ----- Then try latest action log (may contain the check-in note) -----
            $ctx         = $this->latestActionContext($asset);
            $logNote     = $ctx['note'] ?: null;

            // ----- Finally fall back to the asset's notes column -----
            $noteText    = $incomingNote ?? $logNote ?? (trim((string) $asset->notes) ?: '—');

            // ----- Who checked it in? Prefer log actor, then the current auth user -----
            $checkedInBy = $ctx['user'] ?: (function () {
                $u = Auth::user();
                if (! $u) return '—';
                $name = trim(($u->first_name ?? '').' '.($u->last_name ?? ''));
                return $name !== '' ? $name : ($u->username ?? $u->email ?? '—');
            })();

            // ----- Email -----
            $assetUrl = url('/hardware/'.$asset->id);
            $subject = sprintf('[Snipe-IT] Repair Ticket — %s • %s',
                $asset->asset_tag ?: 'No Tag',
                optional($asset->model)->name ?: 'Unknown Model'
            );

            $html = <<<HTML
<!doctype html>
<html>
  <body style="font-family: system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif; line-height:1.5; color:#111;">
    <div style="max-width:720px; margin:0 auto; border:1px solid #e5e7eb; border-radius:12px; padding:20px;">
      <h2 style="margin:0 0 8px;">🛠️ Asset moved to <span style="color:#b45309;">REPAIR</span></h2>
      <p style="margin:0 0 16px; color:#4b5563;">Please review the details below.</p>

      <table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;">
        <tr><td style="padding:8px 0; width:200px; color:#6b7280;">Asset Tag</td>
            <td style="padding:8px 0;"><strong>{$this->esc($asset->asset_tag ?? '—')}</strong></td></tr>
        <tr><td style="padding:8px 0; color:#6b7280;">Model</td>
            <td style="padding:8px 0;">{$this->esc(optional($asset->model)->name ?? '—')}</td></tr>
        <tr><td style="padding:8px 0; color:#6b7280;">Serial</td>
            <td style="padding:8px 0;">{$this->esc($asset->serial ?? '—')}</td></tr>
        <tr><td style="padding:8px 0; color:#6b7280;">Assigned To</td>
            <td style="padding:8px 0;">{$this->esc($assignedDisplay)}</td></tr>
        <tr><td style="padding:8px 0; color:#6b7280;">Current Location</td>
            <td style="padding:8px 0;">{$this->esc($currentLocationName)}</td></tr>
        <tr><td style="padding:8px 0; color:#6b7280;">Main (Default) Location</td>
            <td style="padding:8px 0;">{$this->esc($mainLocationName)}</td></tr>
        <tr><td style="padding:8px 0; color:#6b7280;">Checked in by</td>
            <td style="padding:8px 0;">{$this->esc($checkedInBy)}</td></tr>
        <tr><td style="padding:8px 0; color:#6b7280;">Status</td>
            <td style="padding:8px 0;">ID {$asset->status_id} → Repair</td></tr>
        <tr><td style="padding:8px 0; color:#6b7280;">Changed At</td>
            <td style="padding:8px 0;">{$this->esc(now()->toDateTimeString())}</td></tr>
      </table>

      <div style="margin-top:16px; padding:12px; background:#f9fafb; border:1px solid #e5e7eb; border-radius:8px;">
        <div style="font-weight:600; margin-bottom:4px;">Repair Reason / Notes</div>
        <div style="white-space:pre-wrap;">{$this->esc($noteText)}</div>
      </div>

      <p style="margin-top:16px;">
        <a href="{$this->esc($assetUrl)}" style="display:inline-block; background:#111827; color:#fff; text-decoration:none; padding:10px 14px; border-radius:8px;">Open in Snipe-IT</a>
      </p>
    </div>
    <p style="color:#9ca3af; font-size:12px; margin-top:12px;">This message was sent automatically by Snipe-IT when an asset moved to Repair.</p>
  </body>
</html>
HTML;

            Mail::html($html, function ($m) use ($subject) {
                $m->to('support@hart.k12.ga.us')->subject($subject);
            });

            Log::info('Repair email sent', ['asset_id' => $asset->id]);

        } catch (\Throwable $e) {
            Log::error('AssetObserver failed to send repair email', [
                'asset_id' => $asset->id ?? null,
                'err'      => $e->getMessage(),
            ]);
        }
    }

    /**
     * Pull the most relevant recent action log entry (note + actor).
     */
    private function latestActionContext(Asset $asset): array
    {
        if ($settings = Setting::getSettings()) {
            $tag = $asset->asset_tag;
            $prefix = (string)($settings->auto_increment_prefix ?? '');
            $number = substr($tag, strlen($prefix));
            // IF - auto_increment_assets is on, AND (there is no prefix OR the prefix matches the start of the tag)
            //      AND the rest of the string after the prefix is all digits, THEN...
            if ($settings->auto_increment_assets && ($prefix=='' || strpos($tag, $prefix) === 0) && preg_match('/\d+/',$number) === 1) {
                // new way of auto-trueing-up auto_increment ID's
                $next_asset_tag = intval($number, 10) + 1;
                // we had to use 'intval' because the $number could be '01234' and
                // might get interpreted in Octal instead of decimal

        $candidates = [
            ['cls' => 'App\Models\Actionlog', 'note_cols' => ['note','notes','log'], 'actor_cols' => ['created_by','user_id'], 'scopes' => ['item_type','item_id']],
            ['cls' => 'App\Models\ActionLog', 'note_cols' => ['note','notes','log'], 'actor_cols' => ['created_by','user_id'], 'scopes' => ['item_type','item_id']],
            ['cls' => 'App\Models\AssetLog',  'note_cols' => ['note','notes','log'], 'actor_cols' => ['created_by','user_id'], 'scopes' => ['target_id']],
        ];

        $actionCols = ['action_type','action','logaction','event'];
        $preferActions = ['checkin','check-in','checkedin','status updated','status change','repair','set status','move to repair'];

        foreach ($candidates as $cand) {
            if (!class_exists($cand['cls'])) continue;

            try {
                $m     = new $cand['cls'];
                $table = $m->getTable();

                $q = $cand['cls']::query();

                if (in_array('item_type', $cand['scopes'], true)
                    && \Schema::hasColumn($table, 'item_type')
                    && \Schema::hasColumn($table, 'item_id')) {
                    $q->where('item_type', Asset::class)->where('item_id', $asset->id);
                } elseif (in_array('target_id', $cand['scopes'], true)
                    && \Schema::hasColumn($table, 'target_id')) {
                    $q->where('target_id', $asset->id);
                } else {
                    continue;
                }

                if (\Schema::hasColumn($table, 'created_at')) {
                    $q->orderByDesc('created_at');
                } else {
                    $q->orderByDesc('id');
                }

                $rows = $q->limit(25)->get();

                $best = null; $bestWeight = -1;
                foreach ($rows as $row) {
                    $note = null;
                    foreach ($cand['note_cols'] as $col) {
                        if (isset($row->{$col}) && is_string($row->{$col}) && trim($row->{$col}) !== '') {
                            $note = trim($row->{$col});
                            break;
                        }
                    }

                    $action = null;
                    foreach ($actionCols as $acol) {
                        if (isset($row->{$acol}) && is_string($row->{$acol}) && $row->{$acol} !== '') {
                            $action = strtolower($row->{$acol});
                            break;
                        }
                    }

                    $weight = 0;
                    if ($note) $weight += 5;
                    if ($action) {
                        foreach ($preferActions as $pa) {
                            if (str_contains($action, $pa)) { $weight += 5; break; }
                        }
                    }

                    if ($weight > $bestWeight) { $best = $row; $bestWeight = $weight; }
                    if ($bestWeight >= 9) break;
                }

                if ($best) {
                    // note
                    foreach ($cand['note_cols'] as $col) {
                        if (isset($best->{$col}) && is_string($best->{$col}) && trim($best->{$col}) !== '') {
                            $out['note'] = trim($best->{$col});
                            break;
                        }
                    }

                    // actor (prefer created_by)
                    $actorId = null;
                    foreach ($cand['actor_cols'] as $acol) {
                        if (isset($best->{$acol}) && $best->{$acol}) { $actorId = (int)$best->{$acol}; break; }
                    }
                    if ($actorId) {
                        if ($u = User::find($actorId)) {
                            $out['user'] = trim(($u->first_name ?? '').' '.($u->last_name ?? '')) ?: ($u->username ?? $u->email ?? "User #{$actorId}");
                        }
                    }

                    return $out;
                }

            } catch (\Throwable $e) {
                Log::warning('latestActionContext failed', ['cls' => $cand['cls'], 'err' => $e->getMessage()]);
            }
        }

        return $out;
    }

    private function esc($v): string
    {
        return e((string) $v);
    }
}

