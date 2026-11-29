@if (! empty($missing))
    <div style="background: #ffffff; border: 1px solid #fecaca; border-radius: 10px; padding: 14px; margin-top: 10px;">
        <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 10px;">
            <div>
                <div style="font-weight: 700; font-size: 13px; color: #991b1b;">
                    Siswa SIMAK Tidak Ditemukan di Dapodik ({{ count($missing) }} siswa)
                </div>
                <div style="font-size: 12px; color: #b91c1c;">
                    Siswa berikut tidak dihapus otomatis. Unduh daftar CSV untuk meninjau apakah siswa sudah lulus (alumni) atau mutasi keluar.
                </div>
            </div>
            <x-filament::button type="button" wire:click="downloadMissingStudentsCsv" size="sm" color="danger" icon="heroicon-o-arrow-down-tray">
                Download CSV ({{ count($missing) }})
            </x-filament::button>
        </div>

        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 12px;">
                <thead>
                    <tr style="background: #fef2f2; text-align: left; border-bottom: 1px solid #fecaca;">
                        <th style="padding: 6px 10px;">No</th>
                        <th style="padding: 6px 10px;">Nama Siswa</th>
                        <th style="padding: 6px 10px;">NISN</th>
                        <th style="padding: 6px 10px;">NIS</th>
                        <th style="padding: 6px 10px;">Kelas SIMAK</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach (array_slice($missing, 0, 25) as $idx => $item)
                        <tr style="border-bottom: 1px solid #f1f5f9;">
                            <td style="padding: 6px 10px;">{{ $idx + 1 }}</td>
                            <td style="padding: 6px 10px;">{{ $item['name'] }}</td>
                            <td style="padding: 6px 10px;"><code>{{ $item['nisn'] }}</code></td>
                            <td style="padding: 6px 10px;"><code>{{ $item['nis'] }}</code></td>
                            <td style="padding: 6px 10px;">{{ $item['class_name'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if (count($missing) > 25)
            <div style="font-size: 11.5px; color: #64748b; margin-top: 8px;">
                Menampilkan 25 dari {{ count($missing) }} siswa. Gunakan tombol Download CSV untuk melihat seluruh daftar.
            </div>
        @endif
    </div>
@endif
