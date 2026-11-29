<x-filament-panels::page>
    {{-- Status Koneksi, Profil Sekolah & Sinkronisasi Terakhir --}}
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; margin-bottom: 24px;">
        <div style="background: {{ $lastConnection ? '#ecfdf5' : '#f8fafc' }}; border: 1px solid {{ $lastConnection ? '#a7f3d0' : '#e2e8f0' }}; border-radius: 14px; padding: 16px 20px;">
            <div style="font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: {{ $lastConnection ? '#047857' : '#64748b' }};">
                Profil Sekolah &amp; Koneksi Dapodik
            </div>
            @if ($lastConnection)
                <div style="font-size: 15px; font-weight: 700; color: #065f46; margin-top: 6px;">
                    Terhubung: {{ $schoolProfile['nama'] ?? $lastConnection['school_name'] ?? '-' }}
                </div>
                <div style="font-size: 12.5px; color: #047857; margin-top: 4px;">
                    NPSN: <code>{{ $schoolProfile['npsn'] ?? $lastConnection['npsn'] ?? '-' }}</code>
                    @if (! empty($schoolProfile['nss']))
                        &middot; NSS: <code>{{ $schoolProfile['nss'] }}</code>
                    @endif
                    @if (! empty($lastConnection['semester_id']))
                        &middot; Semester: <code>{{ $lastConnection['semester_id'] }}</code>
                    @endif
                </div>
                @if (! empty($schoolProfile['alamat_jalan']))
                    <div style="font-size: 12px; color: #065f46; margin-top: 4px;">
                        {{ $schoolProfile['alamat_jalan'] }}
                        @if (! empty($schoolProfile['kecamatan'])) , {{ $schoolProfile['kecamatan'] }} @endif
                        @if (! empty($schoolProfile['kabupaten_kota'])) , {{ $schoolProfile['kabupaten_kota'] }} @endif
                    </div>
                @endif
                <div style="font-size: 11.5px; color: #059669; margin-top: 4px;">
                    Terakhir dicek: {{ \Carbon\Carbon::parse($lastConnection['tested_at'])->timezone('Asia/Makassar')->format('d M Y H:i') }} WITA
                </div>
            @else
                <div style="font-size: 14px; font-weight: 600; color: #334155; margin-top: 6px;">
                    Belum Pernah Dites
                </div>
                <div style="font-size: 12.5px; color: #64748b; margin-top: 4px;">
                    Isi URL/IP Dapodik, NPSN, dan Token lalu klik <strong>Tes Koneksi Dapodik</strong>.
                </div>
            @endif
        </div>

        <div style="background: {{ $lastSync ? '#eff6ff' : '#f8fafc' }}; border: 1px solid {{ $lastSync ? '#bfdbfe' : '#e2e8f0' }}; border-radius: 14px; padding: 16px 20px;">
            <div style="font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: {{ $lastSync ? '#1d4ed8' : '#64748b' }};">
                Sinkronisasi Terakhir
            </div>
            @if ($lastSync)
                <div style="font-size: 15px; font-weight: 700; color: #1e3a8a; margin-top: 6px;">
                    {{ \Carbon\Carbon::parse($lastSync['synced_at'])->timezone('Asia/Makassar')->format('d M Y H:i') }} WITA
                </div>
                <div style="font-size: 12.5px; color: #1d4ed8; margin-top: 4px;">
                    Siswa: +{{ $lastSync['created'] ?? 0 }} baru, {{ $lastSync['updated'] ?? 0 }} diperbarui, {{ $lastSync['moved_class'] ?? 0 }} pindah kelas
                </div>
                <div style="font-size: 12px; color: #2563eb; margin-top: 2px;">
                    GTK: +{{ $lastSync['gtk_created'] ?? 0 }}/{{ $lastSync['gtk_updated'] ?? 0 }} &middot; Mapel baru: {{ $lastSync['subjects_created'] ?? 0 }} &middot; Kelas baru: {{ $lastSync['classes_created'] ?? 0 }}
                </div>
                <div style="font-size: 11.5px; color: #2563eb; margin-top: 2px;">
                    {{ $lastSync['missing_count'] ?? 0 }} siswa SIMAK tidak ditemukan di Dapodik
                </div>
            @else
                <div style="font-size: 14px; font-weight: 600; color: #334155; margin-top: 6px;">
                    Belum Ada Riwayat Sinkronisasi
                </div>
                <div style="font-size: 12.5px; color: #64748b; margin-top: 4px;">
                    Gunakan <strong>Preview Perubahan</strong> untuk mengecek data sebelum menyinkronkan.
                </div>
            @endif
        </div>
    </div>

    {{-- Panduan Menautkan Dapodik --}}
    <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 14px; padding: 16px 20px; margin-bottom: 24px;">
        <div style="font-weight: 700; font-size: 14px; color: #1e40af; margin-bottom: 6px;">
            Cara Menautkan SIMAK ke Web Service Dapodik (Sama seperti e-Rapor):
        </div>
        <ol style="margin: 0; padding-left: 18px; font-size: 13px; color: #1e3a8a; line-height: 1.6;">
            <li>Buka aplikasi <strong>Dapodik</strong> sebagai Operator Sekolah, masuk ke menu <strong>Pengaturan &rarr; Web Service</strong>.</li>
            <li>Klik <strong>Tambah</strong>, beri nama aplikasi <code>SIMAK</code>, lalu masukkan <strong>IP Address server SIMAK</strong> (<code>192.168.50.253</code> / <code>100.73.61.126</code>) dan pastikan firewall Windows membuka port <code>5774</code>.</li>
            <li>Salin <strong>Token Web Service</strong> yang dibuat oleh Dapodik dan tempelkan ke kolom Token di bawah beserta URL/IP Dapodik (misal <code>http://192.168.50.xxx:5774</code>) dan NPSN.</li>
            <li>Klik <strong>Tes Koneksi Dapodik</strong>, jalankan <strong>Preview Perubahan</strong>, lalu <strong>Mulai Sinkronisasi Sekarang</strong>.</li>
        </ol>
    </div>

    {{-- Form Pengaturan --}}
    @if (! $processing)
        <form wire:submit="saveSettings" class="space-y-6">
            {{ $this->form }}

            <div style="display: flex; flex-wrap: wrap; gap: 10px; justify-content: space-between; align-items: center; margin-top: 16px;">
                <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                    <x-filament::button type="submit" color="gray" icon="heroicon-o-bookmark" wire:loading.attr="disabled">
                        Simpan Pengaturan
                    </x-filament::button>

                    <x-filament::button type="button" wire:click="testConnection" color="info" icon="heroicon-o-signal" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="testConnection">Tes Koneksi Dapodik</span>
                        <span wire:loading wire:target="testConnection">Menghubungi Dapodik…</span>
                    </x-filament::button>
                </div>

                <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                    <x-filament::button type="button" wire:click="runPreview" color="warning" icon="heroicon-o-eye" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="runPreview">Preview Perubahan (Simulasi)</span>
                        <span wire:loading wire:target="runPreview">Mengambil Data Dapodik…</span>
                    </x-filament::button>

                    <x-filament::button
                        type="button"
                        wire:click="startSync"
                        wire:confirm="Yakin ingin menyinkronkan Profil Sekolah, GTK, Kelas, Mata Pelajaran, dan Siswa dari Dapodik sekarang? Foto, password, dan role admin tetap aman."
                        color="success"
                        icon="heroicon-o-arrow-path"
                        wire:loading.attr="disabled"
                    >
                        <span wire:loading.remove wire:target="startSync">Mulai Sinkronisasi Sekarang</span>
                        <span wire:loading wire:target="startSync">Mengambil Data Dapodik…</span>
                    </x-filament::button>
                </div>
            </div>
        </form>
    @endif

    {{-- Progress Bar Sinkronisasi Chunked --}}
    @if ($processing)
        @php $pct = $totalRows > 0 ? min(100, (int) (($processedRows / $totalRows) * 100)) : 100; @endphp
        <div wire:poll.300ms="processChunk" style="margin-top: 24px;">
            <div style="border: 1px solid #bfdbfe; border-radius: 14px; padding: 24px; background: #eff6ff;">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div style="width: 18px; height: 18px; min-width: 18px; border-radius: 50%; border: 3px solid #bfdbfe; border-top-color: #2563eb; animation: spin 0.8s linear infinite;"></div>
                        <span style="font-size: 14px; font-weight: 700; color: #1e40af;">Menyinkronkan Data Siswa dari Dapodik…</span>
                    </div>
                    <span style="font-size: 22px; font-weight: 700; color: #1d4ed8;">{{ $pct }}%</span>
                </div>

                <div style="width: 100%; background: #dbeafe; border-radius: 9999px; height: 14px; overflow: hidden; margin-bottom: 8px;">
                    <div style="width: {{ $pct }}%; background: #2563eb; height: 14px; border-radius: 9999px; transition: width 0.3s ease;"></div>
                </div>

                <p style="font-size: 12px; color: #475569; text-align: center; margin-bottom: 18px;">
                    {{ number_format($processedRows) }} / {{ number_format($totalRows) }} peserta didik diproses
                </p>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 12px;">
                    <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px; padding: 12px; text-align: center;">
                        <div style="font-size: 22px; font-weight: 700; color: #15803d;">{{ $createdCount }}</div>
                        <div style="font-size: 11px; color: #16a34a;">Ditambahkan</div>
                    </div>
                    <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 10px; padding: 12px; text-align: center;">
                        <div style="font-size: 22px; font-weight: 700; color: #1d4ed8;">{{ $updatedCount }}</div>
                        <div style="font-size: 11px; color: #2563eb;">Diperbarui</div>
                    </div>
                    <div style="background: #fefce8; border: 1px solid #fde68a; border-radius: 10px; padding: 12px; text-align: center;">
                        <div style="font-size: 22px; font-weight: 700; color: #a16207;">{{ $movedClassCount }}</div>
                        <div style="font-size: 11px; color: #ca8a04;">Pindah Kelas</div>
                    </div>
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; text-align: center;">
                        <div style="font-size: 22px; font-weight: 700; color: #475569;">{{ $unchangedCount }}</div>
                        <div style="font-size: 11px; color: #64748b;">Tidak Berubah</div>
                    </div>
                </div>
            </div>
        </div>

        <style>
            @keyframes spin { to { transform: rotate(360deg); } }
        </style>
    @endif

    {{-- Hasil Preview Simulasi --}}
    @if ($previewResults !== null && ! $processing)
        <div style="margin-top: 28px; border: 1px solid #fde68a; background: #fffbeb; border-radius: 14px; padding: 20px;">
            <div style="margin-bottom: 14px;">
                <h3 style="font-size: 16px; font-weight: 700; color: #92400e; margin: 0;">Hasil Preview Simulasi (Database Belum Diubah)</h3>
                <p style="font-size: 12.5px; color: #b45309; margin: 4px 0 0;">
                    GTK: {{ $previewResults['gtk_total'] ?? 0 }} (+{{ $previewResults['gtk_to_create'] ?? 0 }} baru, {{ $previewResults['gtk_to_update'] ?? 0 }} update)
                    &middot; Rombel: {{ $previewResults['rombel_total'] }} (cocok: {{ $previewResults['classes_matched'] }}, baru: {{ $previewResults['classes_to_create'] }}, wali kelas: {{ $previewResults['homeroom_to_update'] }})
                    &middot; Mapel baru: {{ $previewResults['subjects_to_create'] ?? 0 }}, pengampu: {{ $previewResults['assignments_to_link'] ?? 0 }}
                    @if (($previewResults['rooms_to_create'] ?? 0) > 0)
                        &middot; Ruangan baru: {{ $previewResults['rooms_to_create'] }}
                    @endif
                </p>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 12px; margin-bottom: 16px;">
                <div style="background: #ffffff; border: 1px solid #bbf7d0; border-radius: 10px; padding: 12px; text-align: center;">
                    <div style="font-size: 22px; font-weight: 700; color: #15803d;">{{ $previewResults['to_create'] }}</div>
                    <div style="font-size: 11.5px; color: #16a34a;">Siswa Akan Ditambah</div>
                </div>
                <div style="background: #ffffff; border: 1px solid #bfdbfe; border-radius: 10px; padding: 12px; text-align: center;">
                    <div style="font-size: 22px; font-weight: 700; color: #1d4ed8;">{{ $previewResults['to_update'] }}</div>
                    <div style="font-size: 11.5px; color: #2563eb;">Siswa Akan Diperbarui</div>
                </div>
                <div style="background: #ffffff; border: 1px solid #fde68a; border-radius: 10px; padding: 12px; text-align: center;">
                    <div style="font-size: 22px; font-weight: 700; color: #a16207;">{{ $previewResults['to_move_class'] }}</div>
                    <div style="font-size: 11.5px; color: #ca8a04;">Pindah / Masuk Kelas</div>
                </div>
                <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; text-align: center;">
                    <div style="font-size: 22px; font-weight: 700; color: #475569;">{{ $previewResults['unchanged'] }}</div>
                    <div style="font-size: 11.5px; color: #64748b;">Sudah Sesuai</div>
                </div>
                <div style="background: #ffffff; border: 1px solid #fecaca; border-radius: 10px; padding: 12px; text-align: center;">
                    <div style="font-size: 22px; font-weight: 700; color: #b91c1c;">{{ count($previewResults['missing_in_dapodik'] ?? []) }}</div>
                    <div style="font-size: 11.5px; color: #dc2626;">Tidak Ada di Dapodik</div>
                </div>
            </div>

            @if (! empty($previewResults['new_class_names']))
                <div style="font-size: 12.5px; color: #92400e; margin-bottom: 8px;">
                    <strong>Kelas baru yang akan dibuat:</strong> {{ implode(', ', $previewResults['new_class_names']) }}
                </div>
            @endif

            @if (! empty($previewResults['new_subject_names']))
                <div style="font-size: 12.5px; color: #92400e; margin-bottom: 12px;">
                    <strong>Mata pelajaran baru yang akan dibuat:</strong> {{ implode(', ', $previewResults['new_subject_names']) }}
                </div>
            @endif

            @if (! empty($previewResults['sample_changes']))
                <div style="background: #ffffff; border: 1px solid #e5e7eb; border-radius: 10px; overflow-x: auto; margin-bottom: 14px;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 12.5px;">
                        <thead>
                            <tr style="background: #f8fafc; text-align: left; border-bottom: 1px solid #e5e7eb;">
                                <th style="padding: 8px 12px;">Aksi</th>
                                <th style="padding: 8px 12px;">NISN</th>
                                <th style="padding: 8px 12px;">Nama Siswa</th>
                                <th style="padding: 8px 12px;">Perubahan Field</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($previewResults['sample_changes'] as $sample)
                                <tr style="border-bottom: 1px solid #f1f5f9;">
                                    <td style="padding: 8px 12px; font-weight: 600;">{{ $sample['action'] }}</td>
                                    <td style="padding: 8px 12px;"><code>{{ $sample['nisn'] }}</code></td>
                                    <td style="padding: 8px 12px;">{{ $sample['name'] }}</td>
                                    <td style="padding: 8px 12px; color: #475569;">{{ $sample['detail'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if (! empty($previewResults['warnings']))
                <div style="background: #fff; border: 1px solid #fed7aa; border-radius: 10px; padding: 12px; font-size: 12px; color: #9a3412; margin-bottom: 12px;">
                    <strong>Catatan ({{ count($previewResults['warnings']) }}):</strong>
                    <ul style="margin: 6px 0 0; padding-left: 18px;">
                        @foreach (array_slice($previewResults['warnings'], 0, 10) as $w)
                            <li>{{ $w }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @include('filament.pages.partials.dapodik-missing-table', ['missing' => $previewResults['missing_in_dapodik'] ?? []])
        </div>
    @endif

    {{-- Hasil Sinkronisasi Selesai --}}
    @if ($results !== null && ! $processing)
        <div style="margin-top: 28px; border: 1px solid #a7f3d0; background: #ecfdf5; border-radius: 14px; padding: 20px;">
            <h3 style="font-size: 16px; font-weight: 700; color: #065f46; margin: 0 0 6px;">Hasil Sinkronisasi Dapodik</h3>
            <p style="font-size: 12.5px; color: #047857; margin: 0 0 16px;">
                GTK: {{ $results['gtk_total'] ?? 0 }} (+{{ $results['gtk_created'] ?? 0 }} baru, {{ $results['gtk_updated'] ?? 0 }} diperbarui)
                &middot; Rombel: {{ $results['rombel_total'] }} (cocok: {{ $results['classes_matched'] }}, kelas baru: {{ $results['classes_created'] }}, wali kelas: {{ $results['homeroom_updated'] }})
                &middot; Mapel baru: {{ $results['subjects_created'] ?? 0 }}, pengampu ditautkan: {{ $results['assignments_linked'] ?? 0 }}
                @if (($results['rooms_created'] ?? 0) > 0)
                    &middot; Ruangan baru: {{ $results['rooms_created'] }}
                @endif
            </p>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 12px; margin-bottom: 16px;">
                <div style="background: #ffffff; border: 1px solid #bbf7d0; border-radius: 10px; padding: 12px; text-align: center;">
                    <div style="font-size: 22px; font-weight: 700; color: #15803d;">{{ $results['created'] }}</div>
                    <div style="font-size: 11.5px; color: #16a34a;">Siswa Ditambahkan</div>
                </div>
                <div style="background: #ffffff; border: 1px solid #bfdbfe; border-radius: 10px; padding: 12px; text-align: center;">
                    <div style="font-size: 22px; font-weight: 700; color: #1d4ed8;">{{ $results['updated'] }}</div>
                    <div style="font-size: 11.5px; color: #2563eb;">Data Diperbarui</div>
                </div>
                <div style="background: #ffffff; border: 1px solid #fde68a; border-radius: 10px; padding: 12px; text-align: center;">
                    <div style="font-size: 22px; font-weight: 700; color: #a16207;">{{ $results['moved_class'] }}</div>
                    <div style="font-size: 11.5px; color: #ca8a04;">Pindah Kelas</div>
                </div>
                <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; text-align: center;">
                    <div style="font-size: 22px; font-weight: 700; color: #475569;">{{ $results['unchanged'] }}</div>
                    <div style="font-size: 11.5px; color: #64748b;">Sudah Sama</div>
                </div>
                <div style="background: #ffffff; border: 1px solid #fecaca; border-radius: 10px; padding: 12px; text-align: center;">
                    <div style="font-size: 22px; font-weight: 700; color: #b91c1c;">{{ count($results['missing_in_dapodik'] ?? []) }}</div>
                    <div style="font-size: 11.5px; color: #dc2626;">Tidak Ada di Dapodik</div>
                </div>
            </div>

            @if (! empty($results['new_class_names']))
                <div style="font-size: 12.5px; color: #065f46; margin-bottom: 8px;">
                    <strong>Kelas baru yang dibuat:</strong> {{ implode(', ', $results['new_class_names']) }}
                </div>
            @endif

            @if (! empty($results['new_subject_names']))
                <div style="font-size: 12.5px; color: #065f46; margin-bottom: 12px;">
                    <strong>Mata pelajaran baru yang dibuat:</strong> {{ implode(', ', $results['new_subject_names']) }}
                </div>
            @endif

            @if (! empty($results['errors']))
                <div style="background: #fef2f2; border: 1px solid #fecaca; border-radius: 10px; padding: 12px; font-size: 12px; color: #991b1b; margin-bottom: 12px;">
                    <strong>Error ({{ count($results['errors']) }}):</strong>
                    <ul style="margin: 6px 0 0; padding-left: 18px;">
                        @foreach (array_slice($results['errors'], 0, 20) as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if (! empty($results['warnings']))
                <div style="background: #fffbeb; border: 1px solid #fde68a; border-radius: 10px; padding: 12px; font-size: 12px; color: #92400e; margin-bottom: 12px;">
                    <strong>Catatan ({{ count($results['warnings']) }}):</strong>
                    <ul style="margin: 6px 0 0; padding-left: 18px;">
                        @foreach (array_slice($results['warnings'], 0, 20) as $w)
                            <li>{{ $w }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @include('filament.pages.partials.dapodik-missing-table', ['missing' => $results['missing_in_dapodik'] ?? []])
        </div>
    @endif
</x-filament-panels::page>
