<div class="space-y-4 text-sm">
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-gray-50 dark:bg-gray-800/50 rounded-xl p-4 border border-gray-200 dark:border-gray-700">
        <div>
            <div class="text-xs font-medium text-gray-500">Waktu</div>
            <div class="font-semibold text-gray-900 dark:text-gray-100 mt-0.5">
                {{ $log->created_at?->format('d M Y H:i:s') ?? '—' }}
                @if($log->created_at)
                    <span class="text-xs font-normal text-gray-500">({{ $log->created_at->diffForHumans() }})</span>
                @endif
            </div>
        </div>
        <div>
            <div class="text-xs font-medium text-gray-500">Aktivitas</div>
            <div class="font-semibold text-gray-900 dark:text-gray-100 mt-0.5">{{ $log->actionLabel() }}</div>
        </div>
        <div>
            <div class="text-xs font-medium text-gray-500">Pelaku</div>
            <div class="font-semibold text-gray-900 dark:text-gray-100 mt-0.5">{{ $log->actorDisplayName() }}</div>
            @if($log->user)
                <div class="text-xs text-gray-500">
                    Role: {{ $log->user->role }}
                    @if($log->user->email) · {{ $log->user->email }} @endif
                    @if($log->user->nip) · NIP {{ $log->user->nip }} @elseif($log->user->nisn) · NISN {{ $log->user->nisn }} @endif
                </div>
            @endif
        </div>
        <div>
            <div class="text-xs font-medium text-gray-500">Media / Jalur &amp; IP</div>
            <div class="font-semibold text-gray-900 dark:text-gray-100 mt-0.5">
                {{ $log->channelLabel() }} · {{ $log->ip_address ?: '—' }}
            </div>
        </div>
    </div>

    <div class="rounded-xl p-4 border border-gray-200 dark:border-gray-700">
        <div class="text-xs font-medium text-gray-500 mb-1">Ringkasan Kegiatan</div>
        <div class="text-gray-900 dark:text-gray-100 font-medium">{{ $log->summaryText() }}</div>
        @if($log->subject_type)
            <div class="text-xs text-gray-500 mt-1">
                Objek: {{ class_basename($log->subject_type) }} #{{ $log->subject_id }}
            </div>
        @endif
    </div>

    @if($log->user_agent)
        <div class="rounded-xl p-3 bg-gray-50 dark:bg-gray-800/40 border border-gray-200 dark:border-gray-700">
            <div class="text-xs font-medium text-gray-500 mb-1">Perangkat / User-Agent</div>
            <div class="text-xs font-mono text-gray-700 dark:text-gray-300 break-all">{{ $log->user_agent }}</div>
        </div>
    @endif

    @if(! empty($log->changes))
        <div class="rounded-xl p-3 bg-gray-50 dark:bg-gray-800/40 border border-gray-200 dark:border-gray-700">
            <div class="text-xs font-medium text-gray-500 mb-1">Detail Data (JSON)</div>
            <pre class="text-xs font-mono text-gray-700 dark:text-gray-300 whitespace-pre-wrap break-all overflow-x-auto">{{ json_encode($log->changes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
        </div>
    @endif
</div>
