import 'dart:convert';
import 'dart:io';
import 'package:dio/dio.dart';
import '../models/guru_dashboard.dart';
import '../models/guru_extracurricular.dart';
import '../models/guru_models.dart';
import '../models/user.dart';
import 'api_client.dart';

class GuruService {
  GuruService._();

  static Future<GuruDashboard> getDashboard() async {
    final body = await ApiClient.get('/guru/dashboard');
    return GuruDashboard.fromJson(body);
  }

  static Future<List<GuruClass>> getClasses() async {
    final body = await ApiClient.get('/guru/classes');
    return (body['classes'] as List<dynamic>)
        .map((e) => GuruClass.fromJson(e as Map<String, dynamic>))
        .toList();
  }

  static Future<DailyAttendanceSummary> getAttendanceDaily({
    required int classId,
    required String date,
  }) async {
    final body = await ApiClient.get(
      '/guru/attendance/daily',
      params: {'class_id': classId, 'date': date},
    );
    return DailyAttendanceSummary.fromJson(body);
  }

  static Future<RekapAbsensi> getAttendanceRekap({
    required int classId,
    required int month,
    required int year,
  }) async {
    final body = await ApiClient.get(
      '/guru/attendance/rekap',
      params: {'class_id': classId, 'month': month, 'year': year},
    );
    return RekapAbsensi.fromJson(body);
  }

  // ── Permits ────────────────────────────────────────────────────────────────

  static Future<({List<GuruPermit> data, PaginatedMeta meta})> getPermits({
    String status = 'pending',
    int? classId,
    int page = 1,
  }) async {
    final body = await ApiClient.get(
      '/guru/permits',
      params: {
        'status': status,
        if (classId != null) 'class_id': classId,
        'page': page,
      },
    );
    return (
      data: (body['data'] as List<dynamic>)
          .map((e) => GuruPermit.fromJson(e as Map<String, dynamic>))
          .toList(),
      meta: PaginatedMeta.fromJson(body['meta'] as Map<String, dynamic>),
    );
  }

  static Future<String> approvePermit(int id) async {
    final body = await ApiClient.post('/guru/permits/$id/approve');
    return body['message'] as String;
  }

  static Future<String> rejectPermit(int id, String note) async {
    final body = await ApiClient.post(
      '/guru/permits/$id/reject',
      data: {'rejection_note': note},
    );
    return body['message'] as String;
  }

  // ── Forgot Attendance ──────────────────────────────────────────────────────

  static Future<({List<GuruForgotAttendance> data, PaginatedMeta meta})> getForgotAttendance({
    String status = 'pending',
    int? classId,
    int page = 1,
  }) async {
    final body = await ApiClient.get(
      '/guru/forgot-attendance',
      params: {
        'status': status,
        if (classId != null) 'class_id': classId,
        'page': page,
      },
    );
    return (
      data: (body['data'] as List<dynamic>)
          .map((e) => GuruForgotAttendance.fromJson(e as Map<String, dynamic>))
          .toList(),
      meta: PaginatedMeta.fromJson(body['meta'] as Map<String, dynamic>),
    );
  }

  static Future<String> approveForgotAttendance(int id) async {
    final body = await ApiClient.post('/guru/forgot-attendance/$id/approve');
    return body['message'] as String;
  }

  static Future<String> rejectForgotAttendance(int id, String note) async {
    final body = await ApiClient.post(
      '/guru/forgot-attendance/$id/reject',
      data: {'teacher_note': note},
    );
    return body['message'] as String;
  }

  // ── Early Checkouts ────────────────────────────────────────────────────────

  static Future<({List<GuruEarlyCheckout> data, PaginatedMeta meta})> getEarlyCheckouts({
    String status = 'pending',
    int? classId,
    int page = 1,
  }) async {
    final body = await ApiClient.get(
      '/guru/early-checkouts',
      params: {
        'status': status,
        if (classId != null) 'class_id': classId,
        'page': page,
      },
    );
    return (
      data: (body['data'] as List<dynamic>)
          .map((e) => GuruEarlyCheckout.fromJson(e as Map<String, dynamic>))
          .toList(),
      meta: PaginatedMeta.fromJson(body['meta'] as Map<String, dynamic>),
    );
  }

  static Future<String> approveEarlyCheckout(int id, {String? note}) async {
    final body = await ApiClient.post(
      '/guru/early-checkouts/$id/approve',
      data: {'reviewer_note': note},
    );
    return body['message'] as String;
  }

  static Future<String> rejectEarlyCheckout(int id, String note) async {
    final body = await ApiClient.post(
      '/guru/early-checkouts/$id/reject',
      data: {'reviewer_note': note},
    );
    return body['message'] as String;
  }

  // ── Conduct ────────────────────────────────────────────────────────────────

  static Future<List<GuruConductStudent>> getConduct(int classId) async {
    final body = await ApiClient.get(
      '/guru/conduct',
      params: {'class_id': classId},
    );
    return (body['students'] as List<dynamic>)
        .map((e) => GuruConductStudent.fromJson(e as Map<String, dynamic>))
        .toList();
  }

  // ── Conduct API (catat pelanggaran & prestasi) ─────────────────────────────

  static Future<Map<String, List<ConductCategory>>> getConductCategories() async {
    final body = await ApiClient.get('/guru/conduct-categories');
    return {
      'prestasi':    (body['prestasi']    as List<dynamic>).map((e) => ConductCategory.fromJson(e)).toList(),
      'pelanggaran': (body['pelanggaran'] as List<dynamic>).map((e) => ConductCategory.fromJson(e)).toList(),
    };
  }

  static Future<List<SimpleStudent>> getConductStudents({int? classId, String? q}) async {
    final body = await ApiClient.getList(
      '/guru/conduct-students',
      params: {if (classId != null) 'class_id': classId, if (q != null) 'q': q},
    );
    return body.map((e) => SimpleStudent.fromJson(e as Map<String, dynamic>)).toList();
  }

  static Future<List<Map<String, dynamic>>> getConductClasses() async {
    final body = await ApiClient.getList('/guru/conduct-classes');
    return body.cast<Map<String, dynamic>>();
  }

  static Future<String> createConductLog({
    required int studentId,
    required String type,
    // pelanggaran
    String? description,
    String? severity,
    // prestasi perilaku
    int? categoryId,
    // prestasi lomba
    String? prestasiType,
    String? lombaName,
    String? lombaLevel,
    String? lombaRank,
    // both
    String? note,
  }) async {
    final body = await ApiClient.post(
      '/guru/conduct-logs',
      data: {
        'student_id':                      studentId,
        'type':                            type,
        if (description  != null) 'description':   description,
        if (severity     != null) 'severity':       severity,
        if (prestasiType != null) 'prestasi_type':  prestasiType,
        if (categoryId   != null) 'category_id':    categoryId,
        if (lombaName    != null) 'lomba_name':      lombaName,
        if (lombaLevel   != null) 'lomba_level':     lombaLevel,
        if (lombaRank    != null) 'lomba_rank':      lombaRank,
        if (note         != null) 'note':            note,
      },
    );
    return body['message'] as String;
  }

  static Future<Map<String, dynamic>> getConductHistory({
    String? type,
    int? studentId,
    int page = 1,
  }) async {
    return ApiClient.get('/guru/conduct-history', params: {
      if (type != null) 'type': type,
      if (studentId != null) 'student_id': studentId,
      'page': page,
    });
  }

  // ── Teaching Sessions ──────────────────────────────────────────────────────

  static Future<Map<String, dynamic>> getTeachingClasses() async {
    return ApiClient.get('/guru/teaching-classes');
  }

  static Future<({List<TeachingSession> data, PaginatedMeta meta})> getTeachingSessions({
    int? classId, int? month, int? year, int page = 1,
  }) async {
    final body = await ApiClient.get(
      '/guru/teaching-sessions',
      params: {
        if (classId != null) 'class_id': classId,
        if (month != null)   'month': month,
        if (year != null)    'year': year,
        'page': page,
      },
    );
    return (
      data: (body['data'] as List<dynamic>).map((e) => TeachingSession.fromJson(e)).toList(),
      meta: PaginatedMeta.fromJson(body['meta'] as Map<String, dynamic>),
    );
  }

  static Future<TeachingSession> getTeachingSession(int id) async {
    final body = await ApiClient.get('/guru/teaching-sessions/$id');
    return TeachingSession.fromJson(body);
  }

  static Future<List<SimpleStudent>> getSessionClassStudents(int classId, {String? date}) async {
    final body = await ApiClient.getList(
      '/guru/teaching-sessions/class-students/$classId',
      params: {if (date != null) 'date': date},
    );
    return body.map((e) => SimpleStudent.fromJson(e as Map<String, dynamic>)).toList();
  }

  static Future<List<Map<String, dynamic>>> getOccupiedPeriods({
    required int classId,
    required String date,
  }) async {
    final body = await ApiClient.get(
      '/guru/teaching-sessions/occupied-periods',
      params: {
        'class_id': classId,
        'date': date,
      },
    );
    return (body['occupied'] as List<dynamic>? ?? [])
        .cast<Map<String, dynamic>>();
  }

  static Future<String> createTeachingSession({
    required int classId,
    int? subjectId,
    required String date,
    required List<int> periods,
    String? startTime,
    String? endTime,
    String? note,
    required List<Map<String, dynamic>> attendances,
  }) async {
    final body = await ApiClient.post(
      '/guru/teaching-sessions',
      data: {
        'class_id':    classId,
        if (subjectId != null) 'subject_id': subjectId,
        'date':        date,
        'periods':     periods,
        if (startTime != null) 'start_time': startTime,
        if (endTime   != null) 'end_time':   endTime,
        if (note      != null) 'note': note,
        'attendances': attendances,
      },
    );
    return body['message'] as String;
  }

  static Future<String> updateTeachingSession(
    int id, {
    String? materi,
    String? aktivitas,
    String? catatan,
    int? tpId,
    List<Map<String, dynamic>>? attendances,
  }) async {
    final body = await ApiClient.post(
      '/guru/teaching-sessions/$id/update',
      data: {
        if (materi != null) 'materi': materi,
        if (aktivitas != null) 'aktivitas': aktivitas,
        if (catatan != null) 'catatan': catatan,
        if (tpId != null) 'tp_id': tpId,
        if (attendances != null) 'attendances': attendances,
      },
    );
    return body['message'] as String? ?? 'Jurnal mengajar berhasil diperbarui.';
  }

  static Future<String> deleteTeachingSession(int id) async {
    try {
      final body = await ApiClient.post(
        '/guru/teaching-sessions/delete-session',
        data: {'id': id, 'session_id': id},
      );
      return body['message'] as String? ?? 'Jurnal mengajar berhasil dihapus.';
    } catch (_) {
      final body = await ApiClient.post('/guru/teaching-sessions/$id/delete');
      return body['message'] as String? ?? 'Jurnal mengajar berhasil dihapus.';
    }
  }

  static Future<Map<String, dynamic>> exportTeachingSessions({
    required int classId, required int month, required int year,
  }) async {
    return ApiClient.get(
      '/guru/teaching-sessions/export',
      params: {'class_id': classId, 'month': month, 'year': year},
    );
  }

  // ── Tujuan Pembelajaran (TP) ───────────────────────────────────────────────

  static Future<List<TujuanPembelajaran>> getTpList({int? subjectId}) async {
    final body = await ApiClient.getList(
      '/guru/tp',
      params: {if (subjectId != null) 'subject_id': subjectId},
    );
    return body
        .map((e) => TujuanPembelajaran.fromJson(e as Map<String, dynamic>))
        .toList();
  }

  static Future<TujuanPembelajaran> createTp({
    int? subjectId,
    String? gradeLevel,
    String? code,
    required String description,
  }) async {
    final body = await ApiClient.post('/guru/tp', data: {
      if (subjectId != null) 'subject_id': subjectId,
      if (gradeLevel != null && gradeLevel.isNotEmpty) 'grade_level': gradeLevel,
      if (code != null && code.isNotEmpty) 'code': code,
      'description': description,
    });
    return TujuanPembelajaran.fromJson(body['tp'] as Map<String, dynamic>);
  }

  static Future<TujuanPembelajaran> updateTp({
    required int id,
    int? subjectId,
    String? gradeLevel,
    String? code,
    required String description,
  }) async {
    final body = await ApiClient.put('/guru/tp/$id', data: {
      'subject_id':  subjectId,
      'grade_level': (gradeLevel != null && gradeLevel.isNotEmpty) ? gradeLevel : null,
      if (code != null) 'code': code,
      'description': description,
    });
    return TujuanPembelajaran.fromJson(body['tp'] as Map<String, dynamic>);
  }

  static Future<TujuanPembelajaran> toggleTp(int id) async {
    final body = await ApiClient.patch('/guru/tp/$id/toggle');
    return TujuanPembelajaran.fromJson(body['tp'] as Map<String, dynamic>);
  }

  static Future<void> deleteTp(int id) async {
    await ApiClient.delete('/guru/tp/$id');
  }

  // ── Jurnal Guru ────────────────────────────────────────────────────────────

  static Future<({List<TeacherJournal> data, PaginatedMeta meta})> getJournals({
    int? classId, int? month, int? year, int page = 1,
  }) async {
    final body = await ApiClient.get(
      '/guru/journals',
      params: {
        if (classId != null) 'class_id': classId,
        if (month   != null) 'month': month,
        if (year    != null) 'year': year,
        'page': page,
      },
    );
    return (
      data: (body['data'] as List<dynamic>).map((e) => TeacherJournal.fromJson(e)).toList(),
      meta: PaginatedMeta.fromJson(body['meta'] as Map<String, dynamic>),
    );
  }

  static Future<TeacherJournal> getJournal(int id) async {
    final body = await ApiClient.get('/guru/journals/$id');
    return TeacherJournal.fromJson(body);
  }

  static Future<List<SimpleStudent>> getJournalClassStudents(int classId) async {
    final body = await ApiClient.getList('/guru/journals/class-students/$classId');
    return body.map((e) => SimpleStudent.fromJson(e as Map<String, dynamic>)).toList();
  }

  static Future<String> createJournal({
    required int classId,
    int? subjectId,
    required String date,
    int? period,
    int? periodEnd,
    int? tpId,
    String? learningObjectives,
    required String material,
    required String activity,
    String? notes,
    List<Map<String, dynamic>>? absentStudents,
    List<String>? photoPaths,
  }) async {
    final body = await ApiClient.post(
      '/guru/journals',
      data: {
        'class_id':                        classId,
        if (subjectId != null)  'subject_id':  subjectId,
        'date':                            date,
        if (period != null)     'period':      period,
        if (periodEnd != null)  'period_end':  periodEnd,
        if (tpId != null)       'tp_id':       tpId,
        if (learningObjectives != null) 'learning_objectives': learningObjectives,
        'material':            material,
        'activity':            activity,
        if (notes != null)     'notes': notes,
        if (absentStudents != null) 'absent_students': absentStudents,
      },
    );
    final createdId = body['id'] as int?;
    if (createdId != null && photoPaths != null && photoPaths.isNotEmpty) {
      await uploadJournalPhotos(createdId, photoPaths);
    }
    return body['message'] as String;
  }

  static Future<Map<String, dynamic>> uploadJournalPhotos(
    int journalId,
    List<String> filePaths,
  ) async {
    final formData = FormData();
    for (final path in filePaths.take(2)) {
      formData.files.add(MapEntry(
        'photos[]',
        await MultipartFile.fromFile(path, filename: path.split(Platform.pathSeparator).last),
      ));
    }
    return ApiClient.postForm('/guru/journals/$journalId/photos', formData);
  }

  static Future<Map<String, dynamic>> uploadTeachingSessionPhotos(
    int sessionId,
    List<String> filePaths,
  ) async {
    final formData = FormData();
    for (final path in filePaths.take(2)) {
      formData.files.add(MapEntry(
        'photos[]',
        await MultipartFile.fromFile(path, filename: path.split(Platform.pathSeparator).last),
      ));
    }
    return ApiClient.postForm('/guru/teaching-sessions/$sessionId/photos', formData);
  }

  static Future<Map<String, dynamic>> deleteTeachingSessionPhoto(
    int sessionId,
    String photoPath,
  ) async {
    return ApiClient.post(
      '/guru/teaching-sessions/$sessionId/photos/delete',
      data: {'path': photoPath},
    );
  }

  static Future<String> deleteJournal(int id) async {
    try {
      final body = await ApiClient.post(
        '/guru/journals/delete-journal',
        data: {'id': id, 'journal_id': id},
      );
      return body['message'] as String? ?? 'Jurnal berhasil dihapus.';
    } catch (_) {
      final body = await ApiClient.post('/guru/journals/$id/delete');
      return body['message'] as String? ?? 'Jurnal berhasil dihapus.';
    }
  }

  // ── Input Nilai ────────────────────────────────────────────────────────────

  static Future<Map<String, dynamic>> getGradeClasses() async {
    return ApiClient.get('/guru/grades/classes');
  }

  static Future<List<SubjectItem>> getGradeSubjects() async {
    final body = await ApiClient.getList('/guru/grades/subjects');
    return body.map((e) => SubjectItem.fromJson(e as Map<String, dynamic>)).toList();
  }

  static Future<List<SubjectRef>> getSubjects() async {
    try {
      final list = await ApiClient.getList('/guru/grades/subjects');
      return list.map((e) => SubjectRef.fromJson(e as Map<String, dynamic>)).toList();
    } catch (_) {
      return [];
    }
  }

  static Future<({List<StudentGradeRow> students, List<SubjectItem> subjects})> getGrades({
    required int classId,
    required int semester,
    required String academicYear,
  }) async {
    final body = await ApiClient.get(
      '/guru/grades',
      params: {'class_id': classId, 'semester': semester, 'academic_year': academicYear},
    );
    return (
      students: (body['students'] as List<dynamic>).map((e) => StudentGradeRow.fromJson(e as Map<String, dynamic>)).toList(),
      subjects: (body['subjects'] as List<dynamic>).map((e) => SubjectItem.fromJson(e as Map<String, dynamic>)).toList(),
    );
  }

  static Future<String> storeGrade({
    required int studentId,
    required int subjectId,
    required String type,
    required double score,
    required int semester,
    required String academicYear,
    String? notes,
  }) async {
    final body = await ApiClient.post(
      '/guru/grades',
      data: {
        'student_id':    studentId,
        'subject_id':    subjectId,
        'type':          type,
        'score':         score,
        'semester':      semester,
        'academic_year': academicYear,
        if (notes != null) 'notes': notes,
      },
    );
    return body['message'] as String;
  }

  static Future<String> storeGradesBatch({
    required int subjectId,
    required String type,
    required int semester,
    required String academicYear,
    required List<Map<String, dynamic>> grades,
  }) async {
    final body = await ApiClient.post(
      '/guru/grades/batch',
      data: {
        'subject_id':    subjectId,
        'type':          type,
        'semester':      semester,
        'academic_year': academicYear,
        'grades':        grades,
      },
    );
    return (body['message'] as String?) ?? 'Nilai berhasil disimpan.';
  }

  static Future<Map<String, dynamic>> exportGrades({
    required int classId, required int semester, required String academicYear,
  }) async {
    return ApiClient.get(
      '/guru/grades/export',
      params: {'class_id': classId, 'semester': semester, 'academic_year': academicYear},
    );
  }

  // ── BK ─────────────────────────────────────────────────────────────────────

  static Future<List<Map<String, dynamic>>> getBkClasses() async {
    final body = await ApiClient.getList('/guru/bk/classes');
    return body.cast<Map<String, dynamic>>();
  }

  static Future<List<SimpleStudent>> getBkStudents({int? classId, String? q}) async {
    final body = await ApiClient.getList(
      '/guru/bk/students',
      params: {
        if (classId != null) 'class_id': classId,
        if (q != null && q.isNotEmpty) 'q': q,
      },
    );
    return body.map((e) => SimpleStudent.fromJson(e as Map<String, dynamic>)).toList();
  }

  static Future<({List<BkLogItem> data, int currentPage, int lastPage, int total})> getBkLogs({
    int? classId, int? studentId, int page = 1,
  }) async {
    final body = await ApiClient.get(
      '/guru/bk',
      params: {
        if (classId != null)   'class_id': classId,
        if (studentId != null) 'student_id': studentId,
        'page': page,
      },
    );
    return (
      data:        (body['data'] as List<dynamic>).map((e) => BkLogItem.fromJson(e as Map<String, dynamic>)).toList(),
      currentPage: body['current_page'] as int? ?? 1,
      lastPage:    body['last_page'] as int? ?? 1,
      total:       body['total'] as int? ?? 0,
    );
  }

  static Future<String> storeBkLog({
    required int studentId,
    required String coachingNote,
    required String date,
  }) async {
    final body = await ApiClient.post(
      '/guru/bk',
      data: {'student_id': studentId, 'coaching_note': coachingNote, 'date': date},
    );
    return body['message'] as String;
  }

  // ── Sarpras ────────────────────────────────────────────────────────────────

  static Future<SarprasStats> getSarprasStats() async {
    final body = await ApiClient.get('/guru/sarpras/stats');
    return SarprasStats.fromJson(body);
  }

  static Future<Map<String, dynamic>> getSarprasCategories() async {
    return ApiClient.get('/guru/sarpras/categories');
  }

  static Future<({List<AssetItem> data, int currentPage, int lastPage, int total})> getAssets({
    String? category, String? condition, String? q, int page = 1,
  }) async {
    final body = await ApiClient.get(
      '/guru/sarpras/assets',
      params: {
        if (category  != null) 'category': category,
        if (condition != null) 'condition': condition,
        if (q != null && q.isNotEmpty) 'q': q,
        'page': page,
      },
    );
    return (
      data:        (body['data'] as List<dynamic>).map((e) => AssetItem.fromJson(e as Map<String, dynamic>)).toList(),
      currentPage: body['current_page'] as int? ?? 1,
      lastPage:    body['last_page'] as int? ?? 1,
      total:       body['total'] as int? ?? 0,
    );
  }

  static Future<({List<DamageReportItem> data, int currentPage, int lastPage})> getDamageReports({
    String? status, int page = 1,
  }) async {
    final body = await ApiClient.get(
      '/guru/sarpras/damage',
      params: {
        if (status != null) 'status': status,
        'page': page,
      },
    );
    return (
      data:        (body['data'] as List<dynamic>).map((e) => DamageReportItem.fromJson(e as Map<String, dynamic>)).toList(),
      currentPage: body['current_page'] as int? ?? 1,
      lastPage:    body['last_page'] as int? ?? 1,
    );
  }

  static Future<String> storeDamageReport({
    required int assetId,
    required String description,
  }) async {
    final body = await ApiClient.post(
      '/guru/sarpras/damage',
      data: {'asset_id': assetId, 'description': description},
    );
    return body['message'] as String;
  }

  static Future<({List<LoanItem> data, int currentPage, int lastPage})> getLoans({
    String? status, int page = 1,
  }) async {
    final body = await ApiClient.get(
      '/guru/sarpras/loans',
      params: {
        if (status != null) 'status': status,
        'page': page,
      },
    );
    return (
      data:        (body['data'] as List<dynamic>).map((e) => LoanItem.fromJson(e as Map<String, dynamic>)).toList(),
      currentPage: body['current_page'] as int? ?? 1,
      lastPage:    body['last_page'] as int? ?? 1,
    );
  }

  static Future<String> storeLoan({
    int? assetId,
    String? customItemName,
    String? qrCode,
    required String startDate,
    required String endDate,
    required String purpose,
    String? photoPath,
  }) async {
    final fields = <String, dynamic>{
      'start_date': startDate,
      'end_date': endDate,
      'purpose': purpose,
      if (assetId != null) 'asset_id': assetId,
      if (customItemName != null && customItemName.trim().isNotEmpty)
        'custom_item_name': customItemName.trim(),
      if (qrCode != null && qrCode.trim().isNotEmpty) 'qr_code': qrCode.trim(),
    };
    if (photoPath != null && photoPath.isNotEmpty) {
      fields['photo'] = await MultipartFile.fromFile(
        photoPath,
        filename: 'borrow_${DateTime.now().millisecondsSinceEpoch}.jpg',
      );
      final body = await ApiClient.postForm('/guru/sarpras/loans', FormData.fromMap(fields));
      return body['message'] as String;
    }
    final body = await ApiClient.post('/guru/sarpras/loans', data: fields);
    return body['message'] as String;
  }

  static Future<String> returnLoan(int id, {String? returnPhotoPath}) async {
    if (returnPhotoPath != null && returnPhotoPath.isNotEmpty) {
      final formData = FormData.fromMap({
        'return_photo': await MultipartFile.fromFile(
          returnPhotoPath,
          filename: 'return_${DateTime.now().millisecondsSinceEpoch}.jpg',
        ),
      });
      final body = await ApiClient.postForm('/guru/sarpras/loans/$id/return', formData);
      return body['message'] as String;
    }
    final body = await ApiClient.patch('/guru/sarpras/loans/$id/return', data: {});
    return body['message'] as String;
  }

  // ─── Jurnal Bimbingan Guru Wali ──────────────────────────────────────────

  static Future<Map<String, dynamic>> getHomeroomConsultations({String? status}) async {
    final body = await ApiClient.get(
      '/guru/homeroom-consultations',
      params: status != null && status.isNotEmpty ? {'status': status} : null,
    );
    return {
      'student_count': body['student_count'] as int? ?? 0,
      'consultations': (body['consultations'] as List<dynamic>)
          .map((e) => GuruHomeroomConsultation.fromJson(e as Map<String, dynamic>))
          .toList(),
      'counts': GuruHomeroomCounts.fromJson(body['counts'] as Map<String, dynamic>),
    };
  }

  static Future<GuruHomeroomConsultation> scheduleConsultation(int id, String scheduledDate) async {
    final body = await ApiClient.patch(
      '/guru/homeroom-consultations/$id/schedule',
      data: {'scheduled_date': scheduledDate},
    );
    return GuruHomeroomConsultation.fromJson(body['consultation'] as Map<String, dynamic>);
  }

  static Future<GuruHomeroomConsultation> completeConsultation({
    required int    id,
    required String conductedDate,
    required String teacherNote,
    String?         followUp,
  }) async {
    final body = await ApiClient.patch(
      '/guru/homeroom-consultations/$id/complete',
      data: {'conducted_date': conductedDate, 'teacher_note': teacherNote, 'follow_up': followUp},
    );
    return GuruHomeroomConsultation.fromJson(body['consultation'] as Map<String, dynamic>);
  }

  static Future<GuruHomeroomConsultation> cancelConsultation(int id, {String? reason}) async {
    final body = await ApiClient.patch(
      '/guru/homeroom-consultations/$id/cancel',
      data: {'cancelled_reason': reason},
    );
    return GuruHomeroomConsultation.fromJson(body['consultation'] as Map<String, dynamic>);
  }

  // ─── Pembina Ekstrakurikuler (Anggota & Jurnal) ──────────────────────────

  static Future<List<GuruExtraSummary>> getMyExtracurriculars() async {
    final body = await ApiClient.get('/guru/extracurriculars');
    return (body['extracurriculars'] as List<dynamic>? ?? [])
        .map((e) => GuruExtraSummary.fromJson(e as Map<String, dynamic>))
        .toList();
  }

  static Future<List<GuruExtraMember>> getExtracurricularMembers(int extraId) async {
    final body = await ApiClient.get('/guru/extracurriculars/$extraId/members');
    return (body['members'] as List<dynamic>? ?? [])
        .map((e) => GuruExtraMember.fromJson(e as Map<String, dynamic>))
        .toList();
  }

  static Future<({List<GuruExtraJournal> data, int currentPage, int lastPage, int total})>
      getExtracurricularJournals(
    int extraId, {
    int? month,
    int? year,
    int page = 1,
  }) async {
    final body = await ApiClient.get(
      '/guru/extracurriculars/$extraId/journals',
      params: {
        if (month != null) 'month': month,
        if (year != null) 'year': year,
        'page': page,
      },
    );
    final meta = body['meta'] as Map<String, dynamic>? ?? {};
    return (
      data: (body['data'] as List<dynamic>? ?? [])
          .map((e) => GuruExtraJournal.fromJson(e as Map<String, dynamic>))
          .toList(),
      currentPage: (meta['current_page'] as num?)?.toInt() ?? 1,
      lastPage: (meta['last_page'] as num?)?.toInt() ?? 1,
      total: (meta['total'] as num?)?.toInt() ?? 0,
    );
  }

  static Future<({GuruExtraJournal journal, List<GuruExtraAttendanceRow> members})>
      getExtracurricularJournalDetail(int sessionId) async {
    final body = await ApiClient.get('/guru/extracurricular-journals/$sessionId');
    return (
      journal: GuruExtraJournal.fromJson(body['journal'] as Map<String, dynamic>),
      members: (body['members'] as List<dynamic>? ?? [])
          .map((e) => GuruExtraAttendanceRow.fromJson(e as Map<String, dynamic>))
          .toList(),
    );
  }

  static Future<({String message, GuruExtraJournal journal})>
      createExtracurricularJournal(
    int extraId, {
    required String title,
    required String sessionDate,
    required String startTime,
    required String endTime,
    String? location,
    required String material,
    required String activity,
    String? obstacles,
    String? notes,
    File? photo,
    required List<Map<String, dynamic>> attendances,
  }) async {
    final Map<String, dynamic> body;
    if (photo != null) {
      final formData = FormData.fromMap({
        'title': title,
        'session_date': sessionDate,
        'start_time': startTime,
        'end_time': endTime,
        if (location != null && location.isNotEmpty) 'location': location,
        'material': material,
        'activity': activity,
        if (obstacles != null && obstacles.isNotEmpty) 'obstacles': obstacles,
        if (notes != null && notes.isNotEmpty) 'notes': notes,
        'attendances': jsonEncode(attendances),
        'photo': await MultipartFile.fromFile(
          photo.path,
          filename: photo.path.split(Platform.pathSeparator).last,
        ),
      });
      body = await ApiClient.postForm(
        '/guru/extracurriculars/$extraId/journals',
        formData,
      );
    } else {
      body = await ApiClient.post(
        '/guru/extracurriculars/$extraId/journals',
        data: {
          'title': title,
          'session_date': sessionDate,
          'start_time': startTime,
          'end_time': endTime,
          if (location != null && location.isNotEmpty) 'location': location,
          'material': material,
          'activity': activity,
          if (obstacles != null && obstacles.isNotEmpty) 'obstacles': obstacles,
          if (notes != null && notes.isNotEmpty) 'notes': notes,
          'attendances': attendances,
        },
      );
    }
    return (
      message: body['message'] as String? ?? 'Jurnal berhasil disimpan.',
      journal: GuruExtraJournal.fromJson(body['journal'] as Map<String, dynamic>),
    );
  }

  static Future<({String message, GuruExtraJournal journal})>
      updateExtracurricularJournal(
    int sessionId, {
    required String title,
    required String sessionDate,
    required String startTime,
    required String endTime,
    String? location,
    required String material,
    required String activity,
    String? obstacles,
    String? notes,
    File? photo,
    bool removePhoto = false,
    List<Map<String, dynamic>>? attendances,
  }) async {
    final Map<String, dynamic> body;
    if (photo != null) {
      final formData = FormData.fromMap({
        'title': title,
        'session_date': sessionDate,
        'start_time': startTime,
        'end_time': endTime,
        'location': location ?? '',
        'material': material,
        'activity': activity,
        'obstacles': obstacles ?? '',
        'notes': notes ?? '',
        'remove_photo': removePhoto ? '1' : '0',
        if (attendances != null) 'attendances': jsonEncode(attendances),
        'photo': await MultipartFile.fromFile(
          photo.path,
          filename: photo.path.split(Platform.pathSeparator).last,
        ),
      });
      body = await ApiClient.postForm(
        '/guru/extracurricular-journals/$sessionId/update',
        formData,
      );
    } else {
      body = await ApiClient.post(
        '/guru/extracurricular-journals/$sessionId/update',
        data: {
          'title': title,
          'session_date': sessionDate,
          'start_time': startTime,
          'end_time': endTime,
          'location': (location ?? '').isEmpty ? null : location,
          'material': material,
          'activity': activity,
          'obstacles': (obstacles ?? '').isEmpty ? null : obstacles,
          'notes': (notes ?? '').isEmpty ? null : notes,
          'remove_photo': removePhoto,
          if (attendances != null) 'attendances': attendances,
        },
      );
    }
    return (
      message: body['message'] as String? ?? 'Jurnal berhasil diperbarui.',
      journal: GuruExtraJournal.fromJson(body['journal'] as Map<String, dynamic>),
    );
  }

  static Future<({String message, GuruExtraJournal journal})>
      saveExtracurricularAttendance(
    int sessionId,
    List<Map<String, dynamic>> attendances,
  ) async {
    final body = await ApiClient.post(
      '/guru/extracurricular-journals/$sessionId/attendance',
      data: {'attendances': attendances},
    );
    return (
      message: body['message'] as String? ?? 'Absensi berhasil disimpan.',
      journal: GuruExtraJournal.fromJson(body['journal'] as Map<String, dynamic>),
    );
  }

  static Future<String> deleteExtracurricularJournal(int sessionId) async {
    final body = await ApiClient.post(
      '/guru/extracurricular-journals/$sessionId/delete',
    );
    return body['message'] as String? ?? 'Jurnal berhasil dihapus.';
  }

  static Future<String> getExtracurricularMembersPdfUrl(
    int extraId, {
    String? grade,
    int? classId,
  }) async {
    final body = await ApiClient.get(
      '/guru/extracurriculars/$extraId/members-pdf-url',
      params: {
        if (grade != null && grade.isNotEmpty) 'grade': grade,
        if (classId != null) 'class_id': classId,
      },
    );
    return body['url'] as String;
  }

  static Future<GuruExtraGradesData> getExtracurricularGrades(
    int extraId, {
    String? academicYear,
    int? semester,
  }) async {
    final body = await ApiClient.get(
      '/guru/extracurriculars/$extraId/grades',
      params: {
        if (academicYear != null && academicYear.isNotEmpty)
          'academic_year': academicYear,
        if (semester != null) 'semester': semester,
      },
    );
    return GuruExtraGradesData.fromJson(body);
  }

  static Future<String> saveExtracurricularGradesBatch(
    int extraId, {
    required String academicYear,
    required int semester,
    required List<Map<String, dynamic>> grades,
  }) async {
    final body = await ApiClient.post(
      '/guru/extracurriculars/$extraId/grades/batch',
      data: {
        'academic_year': academicYear,
        'semester': semester,
        'grades': grades,
      },
    );
    return body['message'] as String? ?? 'Penilaian berhasil disimpan.';
  }

  static Future<String> getExtracurricularGradesPdfUrl(
    int extraId, {
    required String academicYear,
    required int semester,
  }) async {
    final body = await ApiClient.get(
      '/guru/extracurriculars/$extraId/grades-pdf-url',
      params: {
        'academic_year': academicYear,
        'semester': semester,
      },
    );
    return body['url'] as String;
  }

  // ─── Daftar Ekstrakurikuler Siswa Kelas Wali ─────────────────────────────

  static Future<Map<String, dynamic>> getHomeroomExtracurriculars({
    int? classId,
  }) async {
    return ApiClient.get(
      '/guru/homeroom/extracurriculars',
      params: {
        if (classId != null) 'class_id': classId,
      },
    );
  }

  // ─── Status Login Akun Orang Tua Kelas Wali ──────────────────────────────

  static Future<Map<String, dynamic>> getHomeroomParentLogins({
    int? classId,
  }) async {
    return ApiClient.get(
      '/guru/homeroom/parent-logins',
      params: {
        if (classId != null) 'class_id': classId,
      },
    );
  }

  // ─── Rekap Keaktifan Kelas (Checklist ✓ & Silang ✗) ──────────────────────

  static Future<Map<String, dynamic>> getClassActivityRecap({
    int? classId,
    int? subjectId,
    int? month,
    int? year,
    int baseScore = 75,
    int activeWeight = 2,
    int disruptiveWeight = 3,
    bool withScore = false,
  }) async {
    return ApiClient.get(
      '/guru/teaching-sessions/activity-recap',
      params: {
        if (classId != null) 'class_id': classId,
        if (subjectId != null) 'subject_id': subjectId,
        if (month != null) 'month': month,
        if (year != null) 'year': year,
        'base_score': baseScore,
        'active_weight': activeWeight,
        'disruptive_weight': disruptiveWeight,
        'with_score': withScore ? 1 : 0,
      },
    );
  }
}
