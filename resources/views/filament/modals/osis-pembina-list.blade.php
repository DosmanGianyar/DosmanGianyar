<div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
    <table class="w-full text-left text-sm">
        <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-600 dark:bg-gray-800 dark:text-gray-300">
            <tr>
                <th class="px-3 py-2.5">No.</th>
                <th class="px-3 py-2.5">Jabatan</th>
                <th class="px-3 py-2.5">Nama Pembina</th>
                <th class="px-3 py-2.5">NIP</th>
                <th class="px-3 py-2.5">Bidang / Sekbid</th>
                <th class="px-3 py-2.5">Masa Bakti</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
            @forelse ($pembinas as $index => $item)
                <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                    <td class="px-3 py-2 text-gray-500">{{ $index + 1 }}</td>
                    <td class="px-3 py-2 font-semibold text-amber-700 dark:text-amber-400">
                        {{ $item->position ?: 'Pembina ' . $item->org_name }}
                    </td>
                    <td class="px-3 py-2 font-medium text-gray-900 dark:text-white">{{ $item->teacher_name }}</td>
                    <td class="px-3 py-2 font-mono text-xs text-gray-600 dark:text-gray-300">{{ $item->nip ?: '—' }}</td>
                    <td class="px-3 py-2 text-xs text-gray-700 dark:text-gray-300">{{ $item->division ?: '—' }}</td>
                    <td class="px-3 py-2 text-xs text-gray-600 dark:text-gray-300">{{ $item->period ?: '2026/2027' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="px-4 py-6 text-center text-gray-500">
                        Belum ada data pembina OSIS/MPK yang tercatat.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
