<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        <div class="flex justify-end">
            <x-filament::button type="submit" color="primary" icon="heroicon-o-check">
                Simpan Guru Admin Artikel
            </x-filament::button>
        </div>
    </form>

    @php($teachers = $this->getSelectedTeachers())
    <div class="mt-6 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-5 space-y-3">
        <div class="flex items-center justify-between gap-2">
            <div>
                <h3 class="text-sm font-bold text-gray-900 dark:text-white">
                    Guru Admin Artikel Web Aktif ({{ $teachers->count() }})
                </h3>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    Hak akses di Website DOSMAN: Moderasi &amp; Publikasi semua artikel/ekstra, Galeri, Halaman Navigasi, dan semua Struktur Organisasi (tanpa Sinkron SIMAK &amp; Pengaturan Sistem).
                </p>
            </div>
        </div>

        @if($teachers->isEmpty())
            <p class="text-xs text-gray-500 italic">Belum ada guru yang ditunjuk sebagai Admin Artikel Web.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-gray-200 dark:border-gray-700 text-gray-500 uppercase">
                        <tr>
                            <th class="py-2 pr-4">No</th>
                            <th class="py-2 pr-4">Nama Guru</th>
                            <th class="py-2 pr-4">NIP</th>
                            <th class="py-2">Email Login SIMAK</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach($teachers as $idx => $teacher)
                            <tr>
                                <td class="py-2 pr-4 text-gray-500">{{ $idx + 1 }}</td>
                                <td class="py-2 pr-4 font-semibold text-gray-900 dark:text-white">{{ $teacher->name }}</td>
                                <td class="py-2 pr-4 font-mono text-gray-600 dark:text-gray-300">{{ $teacher->nip ?: '—' }}</td>
                                <td class="py-2 text-gray-600 dark:text-gray-300">{{ $teacher->email ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-filament-panels::page>
