@php
    $changes = $changes ?? [];
    $isPreview = $isPreview ?? false;
    $newCount = 0;
    $filledCount = 0;
    $changedCount = 0;
    foreach ($changes as $entry) {
        $act = $entry['action'] ?? '';
        if ($act === 'Baru') {
            $newCount++;
        } elseif ($act === 'Dilengkapi') {
            $filledCount++;
        } else {
            $changedCount++;
        }
    }
@endphp

@if (! empty($changes))
    <div
        x-data="{
            filterEntity: 'all',
            filterAction: 'all',
            query: '',
            matchRow(entity, action, searchText) {
                if (this.filterEntity !== 'all' && entity !== this.filterEntity) return false;
                if (this.filterAction !== 'all' && action !== this.filterAction) return false;
                if (this.query.trim() !== '' && !searchText.toLowerCase().includes(this.query.trim().toLowerCase())) return false;
                return true;
            }
        }"
        style="background: #ffffff; border: 1px solid #bfdbfe; border-radius: 12px; padding: 16px; margin-bottom: 14px;"
    >
        <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 12px;">
            <div>
                <div style="font-weight: 700; font-size: 13.5px; color: #1e3a8a;">
                    {{ $isPreview ? 'Daftar Perbedaan Data Dapodik vs SIMAK (Simulasi)' : 'Daftar Perubahan Data yang Disinkronkan' }} ({{ count($changes) }} entitas)
                </div>
                <div style="font-size: 12px; color: #475569; margin-top: 2px;">
                    Data kosong di SIMAK otomatis diisi dari Dapodik; jika Dapodik kosong dan SIMAK berisi, data SIMAK tetap dibiarkan.
                </div>
                <div style="display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; font-size: 11.5px;">
                    <span style="background: #dcfce7; color: #166534; padding: 2px 8px; border-radius: 9999px; font-weight: 600;">
                        Baru: {{ $newCount }}
                    </span>
                    <span style="background: #e0f2fe; color: #075985; padding: 2px 8px; border-radius: 9999px; font-weight: 600;">
                        Kosong &rarr; Diisi: {{ $filledCount }}
                    </span>
                    <span style="background: #fef3c7; color: #92400e; padding: 2px 8px; border-radius: 9999px; font-weight: 600;">
                        Berbeda / Diperbarui: {{ $changedCount }}
                    </span>
                </div>
            </div>

            <x-filament::button type="button" wire:click="downloadChangesCsv" size="sm" color="info" icon="heroicon-o-arrow-down-tray">
                Download CSV Perubahan ({{ count($changes) }})
            </x-filament::button>
        </div>

        {{-- Filter & Pencarian Cepat --}}
        <div style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 10px;">
            <select x-model="filterEntity" style="font-size: 12px; border: 1px solid #cbd5e1; border-radius: 8px; padding: 5px 10px; background: #f8fafc; color: #1e293b;">
                <option value="all">Semua Kategori</option>
                <option value="Siswa">Siswa</option>
                <option value="GTK">Guru &amp; Pegawai (GTK)</option>
                <option value="Kelas">Kelas / Rombel</option>
            </select>

            <select x-model="filterAction" style="font-size: 12px; border: 1px solid #cbd5e1; border-radius: 8px; padding: 5px 10px; background: #f8fafc; color: #1e293b;">
                <option value="all">Semua Status</option>
                <option value="Baru">Data Baru</option>
                <option value="Dilengkapi">Kosong di SIMAK &rarr; Diisi</option>
                <option value="Berubah">Berbeda / Diperbarui</option>
            </select>

            <input
                type="text"
                x-model="query"
                placeholder="Cari atas nama, NISN, NIP, atau kolom..."
                style="flex: 1; min-width: 210px; font-size: 12px; border: 1px solid #cbd5e1; border-radius: 8px; padding: 5px 10px; color: #1e293b;"
            />
        </div>

        <div style="overflow-x: auto; max-height: 440px; overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 8px;">
            <table style="width: 100%; border-collapse: collapse; font-size: 12px;">
                <thead style="position: sticky; top: 0; background: #f8fafc; z-index: 1;">
                    <tr style="text-align: left; border-bottom: 1px solid #e2e8f0; color: #334155;">
                        <th style="padding: 8px 10px; width: 42px;">No</th>
                        <th style="padding: 8px 10px; width: 140px;">Kategori &amp; Status</th>
                        <th style="padding: 8px 10px; min-width: 190px;">Atas Nama &amp; Identitas</th>
                        <th style="padding: 8px 10px;">Data yang Berbeda (SIMAK &rarr; Dapodik)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach (array_slice($changes, 0, 200) as $idx => $entry)
                        @php
                            $entityType = $entry['entity_type'] ?? 'Siswa';
                            $action = $entry['action'] ?? 'Berubah';
                            $name = $entry['name'] ?? '-';
                            $identifier = $entry['identifier'] ?? '-';
                            $diffs = $entry['diffs'] ?? [];
                            $searchBlob = implode(' ', array_merge(
                                [$entityType, $action, $name, $identifier],
                                array_map(fn ($d) => ($d['label'] ?? '') . ' ' . ($d['from'] ?? '') . ' ' . ($d['to'] ?? ''), $diffs)
                            ));
                            $badgeStyle = match ($action) {
                                'Baru'       => 'background: #dcfce7; color: #166534;',
                                'Dilengkapi' => 'background: #e0f2fe; color: #075985;',
                                default      => 'background: #fef3c7; color: #92400e;',
                            };
                        @endphp
                        <tr
                            x-show="matchRow(@js($entityType), @js($action), @js($searchBlob))"
                            style="border-bottom: 1px solid #f1f5f9; vertical-align: top;"
                        >
                            <td style="padding: 8px 10px; color: #64748b;">{{ $idx + 1 }}</td>
                            <td style="padding: 8px 10px;">
                                <div style="font-weight: 700; color: #1e293b;">{{ $entityType }}</div>
                                <span style="display: inline-block; margin-top: 3px; font-size: 11px; font-weight: 600; padding: 1px 8px; border-radius: 9999px; {{ $badgeStyle }}">
                                    {{ $action }}
                                </span>
                            </td>
                            <td style="padding: 8px 10px;">
                                <div style="font-weight: 700; color: #0f172a;">{{ $name }}</div>
                                <div style="font-size: 11px; color: #64748b; margin-top: 2px;"><code>{{ $identifier }}</code></div>
                            </td>
                            <td style="padding: 8px 10px;">
                                <div style="display: flex; flex-direction: column; gap: 4px;">
                                    @foreach ($diffs as $diff)
                                        @php
                                            $kind = $diff['kind'] ?? 'changed';
                                            $kindText = $kind === 'filled' ? 'Diisi' : ($kind === 'created' ? 'Baru' : 'Diubah');
                                            $kindColor = $kind === 'filled' ? '#0369a1' : ($kind === 'created' ? '#15803d' : '#b45309');
                                        @endphp
                                        <div style="line-height: 1.4;">
                                            <span style="font-weight: 600; color: #334155;">{{ $diff['label'] ?? $diff['field'] }}</span>:
                                            <span style="color: #64748b;">{{ $diff['from'] ?? '-' }}</span>
                                            <span style="color: #94a3b8;">&rarr;</span>
                                            <span style="font-weight: 600; color: #0f172a;">{{ $diff['to'] ?? '-' }}</span>
                                            <span style="font-size: 10.5px; font-weight: 700; color: {{ $kindColor }};">[{{ $kindText }}]</span>
                                        </div>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if (count($changes) > 200)
            <div style="font-size: 11.5px; color: #64748b; margin-top: 8px;">
                Menampilkan 200 dari {{ count($changes) }} entitas yang berubah. Gunakan tombol <strong>Download CSV Perubahan</strong> di atas untuk mengunduh seluruh daftar lengkap.
            </div>
        @endif
    </div>
@endif
