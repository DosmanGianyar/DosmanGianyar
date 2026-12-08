<x-filament-widgets::widget>
    <x-filament::section>
        {{-- Header --}}
        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <div style="width: 38px; height: 38px; border-radius: 10px; background: #eef2ff; color: #4338ca; display: flex; align-items: center; justify-content: center;">
                    <x-filament::icon icon="heroicon-m-users" style="width: 20px; height: 20px;" />
                </div>
                <div>
                    <h2 style="font-size: 16px; font-weight: 700; margin: 0;">Komposisi Jenis Kelamin Siswa</h2>
                    <p style="font-size: 12px; color: #64748b; margin: 2px 0 0;">
                        Data langsung mengikuti filter angkatan di atas dashboard.
                    </p>
                </div>
            </div>

            <div style="display: flex; align-items: center; gap: 8px;">
                <span style="display: inline-flex; align-items: center; padding: 4px 10px; border-radius: 9999px; font-size: 12px; font-weight: 600; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe;">
                    Filter: {{ $scopeLabel }}
                </span>
                <span style="display: inline-flex; align-items: center; padding: 4px 10px; border-radius: 9999px; font-size: 12px; font-weight: 600; background: #f1f5f9; color: #334155; border: 1px solid #e2e8f0;">
                    Total: {{ number_format($totalStudents) }} Siswa
                </span>
            </div>
        </div>

        {{-- 3 Kartu Statistik --}}
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 14px;">
            {{-- Laki-laki --}}
            <div style="border-radius: 12px; padding: 16px; background: linear-gradient(135deg, #eff6ff 0%, #f8fafc 100%); border: 1px solid #bfdbfe;">
                <div style="display: flex; align-items: center; justify-content: space-between;">
                    <span style="font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #1d4ed8;">
                        Siswa Laki-laki
                    </span>
                    <span style="font-size: 12px; font-weight: 700; color: #2563eb;">
                        {{ number_format($malePct, 1) }}%
                    </span>
                </div>
                <div style="font-size: 28px; font-weight: 800; color: #1e3a8a; margin-top: 6px; line-height: 1.1;">
                    {{ number_format($maleCount) }}
                </div>
                <div style="font-size: 12px; color: #3b82f6; margin-top: 4px;">
                    Terdata jenis kelamin Laki-laki (L)
                </div>
            </div>

            {{-- Perempuan --}}
            <div style="border-radius: 12px; padding: 16px; background: linear-gradient(135deg, #fdf2f8 0%, #fff1f2 100%); border: 1px solid #fbcfe8;">
                <div style="display: flex; align-items: center; justify-content: space-between;">
                    <span style="font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #be185d;">
                        Siswa Perempuan
                    </span>
                    <span style="font-size: 12px; font-weight: 700; color: #db2777;">
                        {{ number_format($femalePct, 1) }}%
                    </span>
                </div>
                <div style="font-size: 28px; font-weight: 800; color: #831843; margin-top: 6px; line-height: 1.1;">
                    {{ number_format($femaleCount) }}
                </div>
                <div style="font-size: 12px; color: #ec4899; margin-top: 4px;">
                    Terdata jenis kelamin Perempuan (P)
                </div>
            </div>

            {{-- Tidak Diketahui --}}
            @php
                $hasUnknown = $unknownCount > 0;
            @endphp
            <div style="border-radius: 12px; padding: 16px; background: {{ $hasUnknown ? 'linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%)' : 'linear-gradient(135deg, #ecfdf5 0%, #f0fdf4 100%)' }}; border: 1px solid {{ $hasUnknown ? '#fde68a' : '#a7f3d0' }};">
                <div style="display: flex; align-items: center; justify-content: space-between;">
                    <span style="font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: {{ $hasUnknown ? '#b45309' : '#047857' }};">
                        Tidak Diketahui
                    </span>
                    <span style="font-size: 12px; font-weight: 700; color: {{ $hasUnknown ? '#d97706' : '#059669' }};">
                        {{ number_format($unknownPct, 1) }}%
                    </span>
                </div>
                <div style="font-size: 28px; font-weight: 800; color: {{ $hasUnknown ? '#78350f' : '#064e3b' }}; margin-top: 6px; line-height: 1.1;">
                    {{ number_format($unknownCount) }}
                </div>
                <div style="font-size: 12px; color: {{ $hasUnknown ? '#b45309' : '#059669' }}; margin-top: 4px;">
                    {{ $hasUnknown ? 'Akun belum terisi jenis kelamin' : 'Semua akun siswa sudah terdata lengkap' }}
                </div>
            </div>
        </div>

        {{-- Bar Proporsi Visual --}}
        @if ($totalStudents > 0)
            <div style="width: 100%; height: 10px; border-radius: 9999px; background: #e2e8f0; overflow: hidden; display: flex; margin-bottom: {{ $unknownCount > 0 ? '16px' : '12px' }};" title="Laki-laki {{ $malePct }}% | Perempuan {{ $femalePct }}% | Tidak Diketahui {{ $unknownPct }}%">
                @if ($malePct > 0)
                    <div style="width: {{ $malePct }}%; background: #2563eb; height: 100%;"></div>
                @endif
                @if ($femalePct > 0)
                    <div style="width: {{ $femalePct }}%; background: #db2777; height: 100%;"></div>
                @endif
                @if ($unknownPct > 0)
                    <div style="width: {{ $unknownPct }}%; background: #d97706; height: 100%;"></div>
                @endif
            </div>
        @endif

        {{-- Lampiran Daftar Akun Tidak Diketahui Jenis Kelaminnya --}}
        @if ($unknownCount > 0)
            <div style="border-radius: 12px; border: 1px solid #fde68a; background: #fffbeb; padding: 14px 16px;">
                <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 10px;">
                    <div style="font-size: 13px; font-weight: 700; color: #92400e;">
                        Akun Siswa Tanpa Data Jenis Kelamin ({{ number_format($unknownCount) }} akun)
                    </div>
                    <span style="font-size: 11.5px; color: #b45309;">
                        Silakan lengkapi jenis kelamin (L / P) melalui profil siswa atau sinkronisasi Dapodik.
                    </span>
                </div>

                <div style="overflow-x: auto; background: #ffffff; border: 1px solid #fde68a; border-radius: 8px;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 12.5px;">
                        <thead>
                            <tr style="background: #fef3c7; text-align: left; border-bottom: 1px solid #fde68a; color: #78350f;">
                                <th style="padding: 8px 10px; width: 42px;">No</th>
                                <th style="padding: 8px 10px;">Nama Akun</th>
                                <th style="padding: 8px 10px;">Email</th>
                                <th style="padding: 8px 10px;">NISN</th>
                                <th style="padding: 8px 10px;">Kelas</th>
                                @if ($canEditUsers)
                                    <th style="padding: 8px 10px; text-align: right;">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($unknownStudents as $idx => $student)
                                <tr style="border-bottom: 1px solid #f1f5f9;">
                                    <td style="padding: 8px 10px; color: #64748b;">{{ $idx + 1 }}</td>
                                    <td style="padding: 8px 10px; font-weight: 600; color: #0f172a;">{{ $student->name }}</td>
                                    <td style="padding: 8px 10px; color: #475569;">{{ $student->email ?: '—' }}</td>
                                    <td style="padding: 8px 10px;"><code>{{ $student->nisn ?: '—' }}</code></td>
                                    <td style="padding: 8px 10px; color: #334155;">{{ $student->schoolClass?->name ?: 'Belum ada kelas' }}</td>
                                    @if ($canEditUsers)
                                        <td style="padding: 8px 10px; text-align: right;">
                                            <a href="{{ \App\Filament\Resources\UserResource::getUrl('edit', ['record' => $student->id]) }}"
                                               style="display: inline-flex; align-items: center; padding: 4px 10px; border-radius: 6px; font-size: 11.5px; font-weight: 600; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; text-decoration: none;">
                                                Lengkapi
                                            </a>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @else
            <div style="border-radius: 10px; border: 1px solid #a7f3d0; background: #ecfdf5; padding: 10px 14px; font-size: 12.5px; font-weight: 500; color: #065f46;">
                Semua akun siswa pada filter <strong>{{ $scopeLabel }}</strong> sudah memiliki data jenis kelamin (L / P).
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
