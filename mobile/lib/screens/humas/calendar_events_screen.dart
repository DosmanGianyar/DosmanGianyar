import 'package:flutter/material.dart';
import '../../services/api_client.dart';
import '../../theme/app_colors.dart';

class CalendarEventsScreen extends StatefulWidget {
  const CalendarEventsScreen({super.key});

  @override
  State<CalendarEventsScreen> createState() => _CalendarEventsScreenState();
}

class _CalendarEventsScreenState extends State<CalendarEventsScreen> {
  static const _monthNames = [
    '',
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
  ];
  static const _dayHeaders = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

  DateTime _focusedMonth = DateTime(DateTime.now().year, DateTime.now().month);
  DateTime? _selectedDate;
  bool _loading = true;
  bool _canCreate = false;
  List<Map<String, dynamic>> _organizerOptions = [];
  List<Map<String, dynamic>> _events = [];

  @override
  void initState() {
    super.initState();
    _loadEvents();
  }

  String _monthParam(DateTime m) =>
      '${m.year}-${m.month.toString().padLeft(2, '0')}';

  String _dateKey(DateTime d) =>
      '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  Future<void> _loadEvents() async {
    if (!mounted) return;
    setState(() => _loading = true);
    try {
      final res = await ApiClient.get(
        '/calendar-events',
        params: {'month': _monthParam(_focusedMonth)},
      );
      if (!mounted) return;
      setState(() {
        _canCreate = res['can_create'] == true;
        _organizerOptions = List<Map<String, dynamic>>.from(
          res['organizer_options'] as List? ?? [],
        );
        _events = List<Map<String, dynamic>>.from(
          res['events'] as List? ?? [],
        );
        _loading = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => _loading = false);
    }
  }

  bool _eventCoversDate(Map<String, dynamic> event, DateTime day) {
    final key = _dateKey(day);
    final start = (event['event_date'] ?? '').toString();
    final end = (event['end_date'] ?? start).toString();
    if (start.isEmpty) return false;
    return key.compareTo(start) >= 0 && key.compareTo(end) <= 0;
  }

  List<Map<String, dynamic>> get _filteredEvents {
    if (_selectedDate == null) {
      final monthPrefix = _monthParam(_focusedMonth);
      return _events.where((e) {
        final s = (e['event_date'] ?? '').toString();
        final en = (e['end_date'] ?? s).toString();
        return s.startsWith(monthPrefix) || en.startsWith(monthPrefix);
      }).toList();
    }
    return _events.where((e) => _eventCoversDate(e, _selectedDate!)).toList();
  }

  void _changeMonth(int delta) {
    setState(() {
      _focusedMonth = DateTime(_focusedMonth.year, _focusedMonth.month + delta);
      _selectedDate = null;
    });
    _loadEvents();
  }

  Future<void> _openCreateSheet() async {
    final created = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => _CreateCalendarEventSheet(
        organizerOptions: _organizerOptions,
        initialDate: _selectedDate ?? DateTime.now(),
      ),
    );
    if (created == true) {
      _loadEvents();
    }
  }

  Future<void> _deleteEvent(int id) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Hapus Agenda?'),
        content: const Text('Agenda ini akan dihapus dari kalender kegiatan.'),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Batal'),
          ),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: AppColors.red600),
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Hapus'),
          ),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await ApiClient.delete('/calendar-events/$id');
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Agenda berhasil dihapus.'),
            backgroundColor: AppColors.emerald600,
          ),
        );
      }
      _loadEvents();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text('Gagal: ${ApiClient.extractError(e)}'),
            backgroundColor: AppColors.red600,
          ),
        );
      }
    }
  }

  Color _typeColor(String type) {
    return switch (type) {
      'lomba' => AppColors.amber700,
      'upacara' => AppColors.red600,
      'rapat' => AppColors.violet600,
      'kemah' => AppColors.emerald700,
      'wisuda' => const Color(0xFF9333EA),
      _ => AppColors.blue600,
    };
  }

  @override
  Widget build(BuildContext context) {
    final firstDayOfMonth = DateTime(_focusedMonth.year, _focusedMonth.month, 1);
    final daysInMonth =
        DateTime(_focusedMonth.year, _focusedMonth.month + 1, 0).day;
    final startOffset = firstDayOfMonth.weekday - 1; // 0 = Senin
    final totalCells = ((startOffset + daysInMonth + 6) ~/ 7) * 7;
    final todayKey = _dateKey(DateTime.now());
    final selectedKey = _selectedDate != null ? _dateKey(_selectedDate!) : null;
    final displayedEvents = _filteredEvents;

    return Scaffold(
      backgroundColor: AppColors.slate100,
      appBar: AppBar(
        title: const Text(
          'Kalender Kegiatan',
          style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
        ),
        backgroundColor: Colors.white,
        foregroundColor: AppColors.slate900,
        elevation: 0,
        actions: [
          TextButton(
            onPressed: () {
              final now = DateTime.now();
              setState(() {
                _focusedMonth = DateTime(now.year, now.month);
                _selectedDate = now;
              });
              _loadEvents();
            },
            child: const Text(
              'Hari Ini',
              style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold),
            ),
          ),
        ],
      ),
      floatingActionButton: _canCreate
          ? FloatingActionButton.extended(
              onPressed: _openCreateSheet,
              backgroundColor: AppColors.blue600,
              foregroundColor: Colors.white,
              icon: const Icon(Icons.add_rounded, size: 20),
              label: const Text(
                'Buat Agenda',
                style: TextStyle(fontWeight: FontWeight.bold, fontSize: 12.5),
              ),
            )
          : null,
      body: RefreshIndicator(
        onRefresh: _loadEvents,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: EdgeInsets.fromLTRB(16, 14, 16, _canCreate ? 88 : 28),
          children: [
            // ─── Kartu Kalender Bulanan ──────────────────────────────────
            Container(
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(16),
                border: Border.all(color: AppColors.gray200),
                boxShadow: AppShadow.sm,
              ),
              padding: const EdgeInsets.fromLTRB(12, 12, 12, 14),
              child: Column(
                children: [
                  Row(
                    children: [
                      IconButton(
                        icon: const Icon(Icons.chevron_left_rounded),
                        onPressed: () => _changeMonth(-1),
                      ),
                      Expanded(
                        child: Text(
                          '${_monthNames[_focusedMonth.month]} ${_focusedMonth.year}',
                          textAlign: TextAlign.center,
                          style: const TextStyle(
                            fontSize: 15,
                            fontWeight: FontWeight.bold,
                            color: AppColors.slate900,
                          ),
                        ),
                      ),
                      IconButton(
                        icon: const Icon(Icons.chevron_right_rounded),
                        onPressed: () => _changeMonth(1),
                      ),
                    ],
                  ),
                  const SizedBox(height: 6),
                  Row(
                    children: _dayHeaders
                        .map(
                          (d) => Expanded(
                            child: Text(
                              d,
                              textAlign: TextAlign.center,
                              style: TextStyle(
                                fontSize: 11,
                                fontWeight: FontWeight.bold,
                                color: d == 'Min'
                                    ? AppColors.red500
                                    : AppColors.gray500,
                              ),
                            ),
                          ),
                        )
                        .toList(),
                  ),
                  const SizedBox(height: 8),
                  GridView.builder(
                    shrinkWrap: true,
                    physics: const NeverScrollableScrollPhysics(),
                    gridDelegate:
                        const SliverGridDelegateWithFixedCrossAxisCount(
                      crossAxisCount: 7,
                      childAspectRatio: 1.05,
                    ),
                    itemCount: totalCells,
                    itemBuilder: (_, idx) {
                      final dayNum = idx - startOffset + 1;
                      if (dayNum < 1 || dayNum > daysInMonth) {
                        return const SizedBox.shrink();
                      }
                      final cellDate = DateTime(
                        _focusedMonth.year,
                        _focusedMonth.month,
                        dayNum,
                      );
                      final cellKey = _dateKey(cellDate);
                      final isToday = cellKey == todayKey;
                      final isSelected = cellKey == selectedKey;
                      final dayEvents = _events
                          .where((e) => _eventCoversDate(e, cellDate))
                          .toList();

                      return GestureDetector(
                        onTap: () {
                          setState(() {
                            _selectedDate = isSelected ? null : cellDate;
                          });
                        },
                        child: Container(
                          margin: const EdgeInsets.all(2),
                          decoration: BoxDecoration(
                            color: isSelected
                                ? AppColors.blue600
                                : isToday
                                    ? AppColors.blue50
                                    : Colors.transparent,
                            borderRadius: BorderRadius.circular(10),
                            border: isToday && !isSelected
                                ? Border.all(color: AppColors.blue600, width: 1.2)
                                : null,
                          ),
                          child: Column(
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: [
                              Text(
                                '$dayNum',
                                style: TextStyle(
                                  fontSize: 12.5,
                                  fontWeight: isSelected || isToday || dayEvents.isNotEmpty
                                      ? FontWeight.bold
                                      : FontWeight.w500,
                                  color: isSelected
                                      ? Colors.white
                                      : cellDate.weekday == DateTime.sunday
                                          ? AppColors.red500
                                          : AppColors.gray800,
                                ),
                              ),
                              if (dayEvents.isNotEmpty) ...[
                                const SizedBox(height: 2),
                                Row(
                                  mainAxisAlignment: MainAxisAlignment.center,
                                  children: dayEvents.take(3).map((ev) {
                                    return Container(
                                      width: 5,
                                      height: 5,
                                      margin: const EdgeInsets.symmetric(horizontal: 1),
                                      decoration: BoxDecoration(
                                        shape: BoxShape.circle,
                                        color: isSelected
                                            ? Colors.white
                                            : _typeColor((ev['type'] ?? 'kegiatan').toString()),
                                      ),
                                    );
                                  }).toList(),
                                ),
                              ],
                            ],
                          ),
                        ),
                      );
                    },
                  ),
                ],
              ),
            ),
            const SizedBox(height: 16),

            // ─── Header Daftar Agenda ────────────────────────────────────
            Row(
              children: [
                Expanded(
                  child: Text(
                    _selectedDate == null
                        ? 'Agenda ${_monthNames[_focusedMonth.month]} ${_focusedMonth.year} (${displayedEvents.length})'
                        : 'Agenda ${_selectedDate!.day} ${_monthNames[_selectedDate!.month]} (${displayedEvents.length})',
                    style: const TextStyle(
                      fontSize: 13.5,
                      fontWeight: FontWeight.bold,
                      color: AppColors.gray800,
                    ),
                  ),
                ),
                if (_selectedDate != null)
                  TextButton(
                    onPressed: () => setState(() => _selectedDate = null),
                    child: const Text(
                      'Semua Bulan Ini',
                      style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.bold),
                    ),
                  ),
              ],
            ),
            const SizedBox(height: 8),

            if (_loading)
              const Center(
                child: Padding(
                  padding: EdgeInsets.all(24),
                  child: CircularProgressIndicator(),
                ),
              )
            else if (displayedEvents.isEmpty)
              Container(
                padding: const EdgeInsets.symmetric(vertical: 28, horizontal: 16),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(14),
                  border: Border.all(color: AppColors.gray200),
                ),
                child: Column(
                  children: [
                    const Icon(Icons.event_available_rounded, size: 36, color: AppColors.gray300),
                    const SizedBox(height: 8),
                    Text(
                      _selectedDate == null
                          ? 'Belum ada agenda kegiatan pada bulan ini'
                          : 'Tidak ada agenda pada tanggal ini',
                      style: const TextStyle(fontSize: 13, color: AppColors.gray500),
                    ),
                  ],
                ),
              )
            else
              ...displayedEvents.map((ev) {
                final type = (ev['type'] ?? 'kegiatan').toString();
                final accent = _typeColor(type);
                final start = (ev['event_date'] ?? '').toString();
                final end = (ev['end_date'] ?? start).toString();
                final dateLabel = start == end ? start : '$start s/d $end';
                final startTime = (ev['start_time'] ?? '').toString();
                final endTime = (ev['end_time'] ?? '').toString();
                final timeLabel = startTime.isNotEmpty
                    ? (endTime.isNotEmpty ? '$startTime–$endTime WITA' : '$startTime WITA')
                    : '';
                final location = (ev['location'] ?? '').toString();
                final desc = (ev['description'] ?? '').toString();
                final canDelete = ev['can_delete'] == true;

                return Container(
                  margin: const EdgeInsets.only(bottom: 10),
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(14),
                    border: Border.all(color: AppColors.gray200),
                    boxShadow: AppShadow.sm,
                  ),
                  padding: const EdgeInsets.all(14),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                            decoration: BoxDecoration(
                              color: accent.withValues(alpha: 0.12),
                              borderRadius: BorderRadius.circular(8),
                            ),
                            child: Text(
                              (ev['type_label'] ?? type).toString(),
                              style: TextStyle(
                                fontSize: 10,
                                fontWeight: FontWeight.bold,
                                color: accent,
                              ),
                            ),
                          ),
                          const SizedBox(width: 6),
                          Expanded(
                            child: Text(
                              (ev['organizer'] ?? 'Sekolah').toString(),
                              style: const TextStyle(
                                fontSize: 11,
                                fontWeight: FontWeight.w600,
                                color: AppColors.gray600,
                              ),
                              overflow: TextOverflow.ellipsis,
                            ),
                          ),
                          if (canDelete)
                            InkWell(
                              onTap: () => _deleteEvent(ev['id'] as int),
                              child: const Padding(
                                padding: EdgeInsets.all(4),
                                child: Icon(Icons.delete_outline_rounded, size: 17, color: AppColors.red500),
                              ),
                            ),
                        ],
                      ),
                      const SizedBox(height: 6),
                      Text(
                        (ev['title'] ?? '').toString(),
                        style: const TextStyle(
                          fontSize: 14.5,
                          fontWeight: FontWeight.bold,
                          color: AppColors.slate900,
                        ),
                      ),
                      const SizedBox(height: 6),
                      Row(
                        children: [
                          Icon(Icons.calendar_today_rounded, size: 13, color: accent),
                          const SizedBox(width: 6),
                          Expanded(
                            child: Text(
                              timeLabel.isNotEmpty ? '$dateLabel · $timeLabel' : dateLabel,
                              style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600, color: AppColors.gray700),
                            ),
                          ),
                        ],
                      ),
                      if (location.isNotEmpty) ...[
                        const SizedBox(height: 4),
                        Row(
                          children: [
                            const Icon(Icons.location_on_outlined, size: 14, color: AppColors.orange600),
                            const SizedBox(width: 5),
                            Expanded(
                              child: Text(
                                location,
                                style: const TextStyle(fontSize: 11.5, color: AppColors.gray600),
                              ),
                            ),
                          ],
                        ),
                      ],
                      if (desc.isNotEmpty) ...[
                        const SizedBox(height: 8),
                        Text(
                          desc,
                          style: const TextStyle(fontSize: 12, color: AppColors.gray600, height: 1.4),
                        ),
                      ],
                    ],
                  ),
                );
              }),
          ],
        ),
      ),
    );
  }
}

class _CreateCalendarEventSheet extends StatefulWidget {
  final List<Map<String, dynamic>> organizerOptions;
  final DateTime initialDate;

  const _CreateCalendarEventSheet({
    required this.organizerOptions,
    required this.initialDate,
  });

  @override
  State<_CreateCalendarEventSheet> createState() =>
      _CreateCalendarEventSheetState();
}

class _CreateCalendarEventSheetState extends State<_CreateCalendarEventSheet> {
  static const _types = <Map<String, String>>[
    {'value': 'kegiatan', 'label': 'Kegiatan Umum / Ekstra'},
    {'value': 'lomba', 'label': 'Lomba / Kompetisi'},
    {'value': 'rapat', 'label': 'Rapat / Pertemuan'},
    {'value': 'upacara', 'label': 'Upacara / Peringatan'},
    {'value': 'wisuda', 'label': 'Wisuda / Pelepasan'},
    {'value': 'lainnya', 'label': 'Lainnya'},
  ];

  int _selectedOrgIdx = 0;
  String _type = 'kegiatan';
  late DateTime _startDate;
  late DateTime _endDate;
  TimeOfDay _startTime = const TimeOfDay(hour: 8, minute: 0);
  TimeOfDay _endTime = const TimeOfDay(hour: 12, minute: 0);
  bool _notifyAll = true;
  bool _submitting = false;

  final _titleCtrl = TextEditingController();
  final _locationCtrl = TextEditingController();
  final _descCtrl = TextEditingController();

  @override
  void initState() {
    super.initState();
    _startDate = widget.initialDate;
    _endDate = widget.initialDate;
    if (widget.organizerOptions.isNotEmpty) {
      _notifyAll = widget.organizerOptions.first['is_school_wide'] == true;
    }
  }

  @override
  void dispose() {
    _titleCtrl.dispose();
    _locationCtrl.dispose();
    _descCtrl.dispose();
    super.dispose();
  }

  String _fmtDate(DateTime d) =>
      '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  String _fmtTime(TimeOfDay t) =>
      '${t.hour.toString().padLeft(2, '0')}:${t.minute.toString().padLeft(2, '0')}';

  Future<void> _pickDate(bool isStart) async {
    final init = isStart ? _startDate : _endDate;
    final first = isStart
        ? DateTime.now().subtract(const Duration(days: 7))
        : _startDate;
    final picked = await showDatePicker(
      context: context,
      initialDate: init.isBefore(first) ? first : init,
      firstDate: first,
      lastDate: DateTime.now().add(const Duration(days: 365)),
    );
    if (picked == null || !mounted) return;
    setState(() {
      if (isStart) {
        _startDate = picked;
        if (_endDate.isBefore(_startDate)) _endDate = _startDate;
      } else {
        _endDate = picked;
      }
    });
  }

  Future<void> _pickTime(bool isStart) async {
    final picked = await showTimePicker(
      context: context,
      initialTime: isStart ? _startTime : _endTime,
    );
    if (picked == null || !mounted) return;
    setState(() {
      if (isStart) {
        _startTime = picked;
      } else {
        _endTime = picked;
      }
    });
  }

  Future<void> _submit() async {
    if (_titleCtrl.text.trim().isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Judul agenda wajib diisi')),
      );
      return;
    }

    setState(() => _submitting = true);
    try {
      final org = widget.organizerOptions.isNotEmpty
          ? widget.organizerOptions[_selectedOrgIdx]
          : null;

      await ApiClient.post(
        '/calendar-events',
        data: {
          'title': _titleCtrl.text.trim(),
          'type': _type,
          'event_date': _fmtDate(_startDate),
          'end_date': _fmtDate(_endDate),
          'start_time': _fmtTime(_startTime),
          'end_time': _fmtTime(_endTime),
          'location': _locationCtrl.text.trim(),
          'description': _descCtrl.text.trim(),
          if (org != null && org['extracurricular_id'] != null)
            'extracurricular_id': org['extracurricular_id'],
          if (org != null) 'organizer_label': org['label'],
          'notify_scope': _notifyAll ? 'all' : 'unit',
        },
      );

      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Agenda tersimpan di kalender & notifikasi terkirim!'),
            backgroundColor: AppColors.emerald600,
          ),
        );
        Navigator.pop(context, true);
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text('Gagal: ${ApiClient.extractError(e)}'),
            backgroundColor: AppColors.red600,
          ),
        );
      }
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final selectedOrg = widget.organizerOptions.isNotEmpty
        ? widget.organizerOptions[_selectedOrgIdx]
        : null;
    final hasUnitOption =
        selectedOrg != null && selectedOrg['extracurricular_id'] != null;

    return Container(
      constraints: BoxConstraints(
        maxHeight: MediaQuery.of(context).size.height * 0.92,
      ),
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      padding: EdgeInsets.fromLTRB(
        20,
        16,
        20,
        MediaQuery.of(context).viewInsets.bottom + 20,
      ),
      child: SingleChildScrollView(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            Row(
              children: [
                const Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'Buat Agenda Kalender',
                        style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                      ),
                      Text(
                        'Otomatis tampil di kalender & mengirim notifikasi HP',
                        style: TextStyle(fontSize: 11, color: AppColors.gray500),
                      ),
                    ],
                  ),
                ),
                IconButton(
                  icon: const Icon(Icons.close),
                  onPressed: () => Navigator.pop(context),
                ),
              ],
            ),
            const SizedBox(height: 12),

            if (widget.organizerOptions.length > 1) ...[
              const Text('Penyelenggara / Unit', style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: AppColors.gray700)),
              const SizedBox(height: 6),
              DropdownButtonFormField<int>(
                initialValue: _selectedOrgIdx,
                decoration: InputDecoration(
                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                  contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                ),
                items: List.generate(
                  widget.organizerOptions.length,
                  (i) => DropdownMenuItem(
                    value: i,
                    child: Text(
                      (widget.organizerOptions[i]['label'] ?? '').toString(),
                      style: const TextStyle(fontSize: 13),
                    ),
                  ),
                ),
                onChanged: (v) {
                  if (v != null) {
                    setState(() {
                      _selectedOrgIdx = v;
                      _notifyAll = widget.organizerOptions[v]['is_school_wide'] == true;
                    });
                  }
                },
              ),
              const SizedBox(height: 12),
            ],

            TextField(
              controller: _titleCtrl,
              textCapitalization: TextCapitalization.sentences,
              decoration: InputDecoration(
                labelText: 'Judul Agenda *',
                hintText: 'Contoh: Rapat Koordinasi OSIS / Kemah Pramuka',
                border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
              ),
            ),
            const SizedBox(height: 12),

            DropdownButtonFormField<String>(
              initialValue: _type,
              decoration: InputDecoration(
                labelText: 'Kategori Kegiatan',
                border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
              ),
              items: _types
                  .map((t) => DropdownMenuItem(value: t['value'], child: Text(t['label']!, style: const TextStyle(fontSize: 13))))
                  .toList(),
              onChanged: (v) {
                if (v != null) setState(() => _type = v);
              },
            ),
            const SizedBox(height: 12),

            Row(
              children: [
                Expanded(
                  child: InkWell(
                    onTap: () => _pickDate(true),
                    borderRadius: BorderRadius.circular(10),
                    child: InputDecorator(
                      decoration: InputDecoration(
                        labelText: 'Tanggal Mulai *',
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                        contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                      ),
                      child: Text(_fmtDate(_startDate), style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600)),
                    ),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: InkWell(
                    onTap: () => _pickDate(false),
                    borderRadius: BorderRadius.circular(10),
                    child: InputDecorator(
                      decoration: InputDecoration(
                        labelText: 'Tanggal Selesai',
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                        contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                      ),
                      child: Text(_fmtDate(_endDate), style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600)),
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 10),

            Row(
              children: [
                Expanded(
                  child: InkWell(
                    onTap: () => _pickTime(true),
                    borderRadius: BorderRadius.circular(10),
                    child: InputDecorator(
                      decoration: InputDecoration(
                        labelText: 'Jam Mulai',
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                        contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                      ),
                      child: Text(_fmtTime(_startTime), style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600)),
                    ),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: InkWell(
                    onTap: () => _pickTime(false),
                    borderRadius: BorderRadius.circular(10),
                    child: InputDecorator(
                      decoration: InputDecoration(
                        labelText: 'Jam Selesai',
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                        contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                      ),
                      child: Text(_fmtTime(_endTime), style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600)),
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 12),

            TextField(
              controller: _locationCtrl,
              decoration: InputDecoration(
                labelText: 'Lokasi Kegiatan',
                hintText: 'Contoh: Aula SMAN 1 Gianyar / Lapangan',
                border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
              ),
            ),
            const SizedBox(height: 12),

            TextField(
              controller: _descCtrl,
              maxLines: 3,
              decoration: InputDecoration(
                labelText: 'Deskripsi / Catatan Agenda',
                hintText: 'Tuliskan rincian singkat kegiatan...',
                border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
              ),
            ),
            const SizedBox(height: 10),

            if (hasUnitOption)
              SwitchListTile.adaptive(
                contentPadding: EdgeInsets.zero,
                title: const Text(
                  'Kirim notifikasi ke seluruh warga sekolah',
                  style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600),
                ),
                subtitle: Text(
                  _notifyAll
                      ? 'Notifikasi dikirim ke seluruh siswa, guru, & orang tua'
                      : 'Notifikasi hanya dikirim ke anggota & pembina ${selectedOrg['label']}',
                  style: const TextStyle(fontSize: 11, color: AppColors.gray500),
                ),
                value: _notifyAll,
                onChanged: (v) => setState(() => _notifyAll = v),
              )
            else
              Container(
                padding: const EdgeInsets.all(10),
                decoration: BoxDecoration(
                  color: AppColors.blue50,
                  borderRadius: BorderRadius.circular(10),
                ),
                child: const Row(
                  children: [
                    Icon(Icons.notifications_active_rounded, size: 16, color: AppColors.blue600),
                    SizedBox(width: 8),
                    Expanded(
                      child: Text(
                        'Menyimpan agenda ini akan otomatis mengirim notifikasi ke seluruh pengguna SIMAK.',
                        style: TextStyle(fontSize: 11, color: AppColors.blue700, fontWeight: FontWeight.w600),
                      ),
                    ),
                  ],
                ),
              ),
            const SizedBox(height: 14),

            SizedBox(
              width: double.infinity,
              child: ElevatedButton.icon(
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.blue600,
                  foregroundColor: Colors.white,
                  padding: const EdgeInsets.symmetric(vertical: 13),
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                ),
                onPressed: _submitting ? null : _submit,
                icon: _submitting
                    ? const SizedBox(
                        width: 16,
                        height: 16,
                        child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                      )
                    : const Icon(Icons.notifications_active_rounded, size: 18),
                label: Text(
                  _submitting ? 'Menyimpan...' : 'SIMPAN & KIRIM NOTIFIKASI',
                  style: const TextStyle(fontWeight: FontWeight.bold),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
