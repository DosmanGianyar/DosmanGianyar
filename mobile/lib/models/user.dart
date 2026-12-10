class OrganizationMembership {
  final int extracurricularId;
  final String name;
  final String fullName;
  final String role;
  final String position;
  final String? division;
  final String? period;
  final bool canManageContent;
  final String? pembinaNames;
  final int? membersCount;

  const OrganizationMembership({
    required this.extracurricularId,
    required this.name,
    required this.fullName,
    required this.role,
    required this.position,
    this.division,
    this.period,
    this.canManageContent = false,
    this.pembinaNames,
    this.membersCount,
  });

  bool get isOsis => name.trim().toUpperCase() == 'OSIS';
  bool get isMpk => name.trim().toUpperCase() == 'MPK';
  bool get isPembina => role == 'pembina';

  factory OrganizationMembership.fromJson(Map<String, dynamic> json) =>
      OrganizationMembership(
        extracurricularId: (json['extracurricular_id'] as num?)?.toInt() ?? 0,
        name: (json['name'] as String? ?? 'OSIS').trim(),
        fullName: (json['full_name'] as String? ?? json['name'] as String? ?? 'OSIS').trim(),
        role: (json['role'] as String? ?? 'member').trim(),
        position: (json['position'] as String? ?? 'Pengurus').trim(),
        division: json['division'] as String?,
        period: json['period'] as String?,
        canManageContent: json['can_manage_content'] == true,
        pembinaNames: json['pembina_names'] as String?,
        membersCount: (json['members_count'] as num?)?.toInt(),
      );

  Map<String, dynamic> toJson() => {
        'extracurricular_id': extracurricularId,
        'name': name,
        'full_name': fullName,
        'role': role,
        'position': position,
        'division': division,
        'period': period,
        'can_manage_content': canManageContent,
        'pembina_names': pembinaNames,
        'members_count': membersCount,
      };
}

class SubjectRef {
  final int    id;
  final String name;
  const SubjectRef({required this.id, required this.name});
  factory SubjectRef.fromJson(Map<String, dynamic> json) => SubjectRef(
    id:   json['id'] as int,
    name: json['name'] as String,
  );
}

/// Informasi badge data baru yang belum dibuka oleh orang tua
class ChildBadgeInfo {
  final bool hasUnread;
  final int count;

  const ChildBadgeInfo({this.hasUnread = false, this.count = 0});

  factory ChildBadgeInfo.fromJson(dynamic json) {
    if (json is Map<String, dynamic>) {
      return ChildBadgeInfo(
        hasUnread: json['has_unread'] == true,
        count: (json['count'] as num?)?.toInt() ?? 0,
      );
    }
    return const ChildBadgeInfo();
  }
}

class ChildBadges {
  final ChildBadgeInfo attendance;
  final ChildBadgeInfo conduct;
  final ChildBadgeInfo achievement;
  final ChildBadgeInfo chat;

  const ChildBadges({
    this.attendance  = const ChildBadgeInfo(),
    this.conduct     = const ChildBadgeInfo(),
    this.achievement = const ChildBadgeInfo(),
    this.chat        = const ChildBadgeInfo(),
  });

  factory ChildBadges.fromJson(dynamic json) {
    if (json is Map<String, dynamic>) {
      return ChildBadges(
        attendance:  ChildBadgeInfo.fromJson(json['attendance']),
        conduct:     ChildBadgeInfo.fromJson(json['conduct']),
        achievement: ChildBadgeInfo.fromJson(json['achievement']),
        chat:        ChildBadgeInfo.fromJson(json['chat']),
      );
    }
    return const ChildBadges();
  }

  ChildBadges copyWith({
    ChildBadgeInfo? attendance,
    ChildBadgeInfo? conduct,
    ChildBadgeInfo? achievement,
    ChildBadgeInfo? chat,
  }) {
    return ChildBadges(
      attendance:  attendance ?? this.attendance,
      conduct:     conduct ?? this.conduct,
      achievement: achievement ?? this.achievement,
      chat:        chat ?? this.chat,
    );
  }
}

/// Ringkasan data anak, dikirim di payload login/me untuk akun orangtua.
class ChildSummary {
  final int         id;
  final String      name;
  final String?     className;
  final String?     photoUrl;
  final ChildBadges badges;

  const ChildSummary({
    required this.id,
    required this.name,
    this.className,
    this.photoUrl,
    this.badges = const ChildBadges(),
  });

  factory ChildSummary.fromJson(Map<String, dynamic> json) => ChildSummary(
    id:        json['id'] as int,
    name:      json['name'] as String,
    className: json['class_name'] as String?,
    photoUrl:  json['photo_url'] as String?,
    badges:    ChildBadges.fromJson(json['badges']),
  );

  ChildSummary copyWith({
    int? id,
    String? name,
    String? className,
    String? photoUrl,
    ChildBadges? badges,
  }) => ChildSummary(
    id:        id ?? this.id,
    name:      name ?? this.name,
    className: className ?? this.className,
    photoUrl:  photoUrl ?? this.photoUrl,
    badges:    badges ?? this.badges,
  );

  String get initials {
    final parts = name.trim().split(' ');
    if (parts.length >= 2) return '${parts[0][0]}${parts[1][0]}'.toUpperCase();
    return name.isNotEmpty ? name[0].toUpperCase() : '?';
  }
}

class User {
  final int id;
  final String name;
  final String email;
  final String role;
  final String? nis;
  final String? nisn;
  final String? nip;
  final String? subject;
  final List<SubjectRef> subjects;
  final String? photoUrl;
  final int?    homeroomClassId;
  final String? homeroomClassName;
  final int? classId;
  final String? className;
  final bool deviceBound;
  final bool mustChangePassword;
  final bool isBk;
  final String? phone;
  final String? address;
  final String? birthDate;
  final String? gender;
  final String? parentName;
  final String? parentPhone;
  final String? angkatan;
  final bool canEditProfile;
  final String? hobbies;
  final String? aspirations;
  final String? rtRw;
  final String? kelurahan;
  final String? kecamatan;
  final String? kabupaten;
  final String? residenceStatus;
  final String? transportation;
  final double? distanceKm;
  final int?    travelTimeMinutes;
  final String? fatherName;
  final String? fatherPhone;
  final String? fatherJob;
  final String? motherName;
  final String? motherPhone;
  final String? motherJob;
  final String? guardianName;
  final String? guardianPhone;
  final String? guardianJob;
  final String? emergencyContactName;
  final String? emergencyContactPhone;
  final String? emergencyContactRelation;
  final String? bloodType;
  final String? medicalHistory;
  final int?    heightCm;
  final int?    weightKg;
  final List<OrganizationMembership> organizations;
  final List<ChildSummary> children;

  const User({
    required this.id,
    required this.name,
    required this.email,
    required this.role,
    this.nis,
    this.nisn,
    this.nip,
    this.subject,
    this.subjects = const [],
    this.photoUrl,
    this.classId,
    this.className,
    this.homeroomClassId,
    this.homeroomClassName,
    required this.deviceBound,
    this.mustChangePassword = false,
    this.isBk = false,
    this.canEditProfile = true,
    this.phone,
    this.address,
    this.birthDate,
    this.gender,
    this.parentName,
    this.parentPhone,
    this.angkatan,
    this.hobbies,
    this.aspirations,
    this.rtRw,
    this.kelurahan,
    this.kecamatan,
    this.kabupaten,
    this.residenceStatus,
    this.transportation,
    this.distanceKm,
    this.travelTimeMinutes,
    this.fatherName,
    this.fatherPhone,
    this.fatherJob,
    this.motherName,
    this.motherPhone,
    this.motherJob,
    this.guardianName,
    this.guardianPhone,
    this.guardianJob,
    this.emergencyContactName,
    this.emergencyContactPhone,
    this.emergencyContactRelation,
    this.bloodType,
    this.medicalHistory,
    this.heightCm,
    this.weightKg,
    this.organizations = const [],
    this.children = const [],
  });

  String get subjectDisplay {
    if (subjects.isNotEmpty) return subjects.map((s) => s.name).join(', ');
    return subject ?? '';
  }

  factory User.fromJson(Map<String, dynamic> json) {
    return User(
      id:                json['id'] as int,
      name:              json['name'] as String,
      email:             json['email'] as String? ?? '',
      role:              json['role'] as String,
      nis:               json['nis'] as String?,
      nisn:              json['nisn'] as String?,
      nip:               json['nip'] as String?,
      subject:           json['subject'] as String?,
      subjects:          (json['subjects'] as List<dynamic>? ?? [])
                             .map((e) => SubjectRef.fromJson(e as Map<String, dynamic>))
                             .toList(),
      photoUrl:          _normalizeUrl(json['photo_url'] as String?),
      classId:           json['class_id'] as int?,
      className:         json['class_name'] as String?,
      homeroomClassId:   json['homeroom_class_id'] as int?,
      homeroomClassName: json['homeroom_class_name'] as String?,
      deviceBound:       json['device_bound'] as bool? ?? false,
      mustChangePassword: json['must_change_password'] as bool? ?? false,
      isBk:              json['is_bk'] as bool? ?? false,
      canEditProfile:    json['can_edit_profile'] as bool? ?? true,
      phone:             json['phone'] as String?,
      address:           json['address'] as String?,
      birthDate:         json['birth_date'] as String?,
      gender:            json['gender'] as String?,
      parentName:        json['parent_name'] as String?,
      parentPhone:       json['parent_phone'] as String?,
      angkatan:          json['angkatan'] as String?,
      hobbies:           json['hobbies'] as String?,
      aspirations:       json['aspirations'] as String?,
      rtRw:              json['rt_rw'] as String?,
      kelurahan:         json['kelurahan'] as String?,
      kecamatan:         json['kecamatan'] as String?,
      kabupaten:         json['kabupaten'] as String?,
      residenceStatus:   json['residence_status'] as String?,
      transportation:     json['transportation'] as String?,
      distanceKm:        (json['distance_km'] as num?)?.toDouble(),
      travelTimeMinutes: json['travel_time_minutes'] as int?,
      fatherName:        json['father_name'] as String?,
      fatherPhone:       json['father_phone'] as String?,
      fatherJob:         json['father_job'] as String?,
      motherName:        json['mother_name'] as String?,
      motherPhone:       json['mother_phone'] as String?,
      motherJob:         json['mother_job'] as String?,
      guardianName:      json['guardian_name'] as String?,
      guardianPhone:     json['guardian_phone'] as String?,
      guardianJob:       json['guardian_job'] as String?,
      emergencyContactName:     json['emergency_contact_name'] as String?,
      emergencyContactPhone:    json['emergency_contact_phone'] as String?,
      emergencyContactRelation: json['emergency_contact_relation'] as String?,
      bloodType:         json['blood_type'] as String?,
      medicalHistory:    json['medical_history'] as String?,
      heightCm:          json['height_cm'] as int?,
      weightKg:          json['weight_kg'] as int?,
      organizations:     (json['organizations'] as List<dynamic>? ?? [])
                             .map((e) => OrganizationMembership.fromJson(e as Map<String, dynamic>))
                             .toList(),
      children:          (json['children'] as List<dynamic>? ?? [])
                             .map((e) => ChildSummary.fromJson(e as Map<String, dynamic>))
                             .toList(),
    );
  }

  Map<String, dynamic> toJson() => {
    'id':                 id,
    'name':               name,
    'email':              email,
    'role':               role,
    'nis':                nis,
    'nisn':               nisn,
    'nip':                nip,
    'subject':            subject,
    'photo_url':          photoUrl,
    'class_id':           classId,
    'class_name':         className,
    'homeroom_class_id':  homeroomClassId,
    'homeroom_class_name': homeroomClassName,
    'device_bound':       deviceBound,
    'must_change_password': mustChangePassword,
    'phone':              phone,
    'address':            address,
    'birth_date':         birthDate,
    'gender':             gender,
    'parent_name':        parentName,
    'parent_phone':       parentPhone,
    'angkatan':           angkatan,
    'organizations':      organizations.map((o) => o.toJson()).toList(),
    'children':           children.map((c) => {
      'id': c.id, 'name': c.name, 'class_name': c.className, 'photo_url': c.photoUrl,
    }).toList(),
  };

  String get displayId => nis ?? nisn ?? nip ?? email;

  bool get isSiswa => role.startsWith('siswa');

  String get roleLabel => switch (role) {
    'siswa'           => 'Siswa',
    'siswa_pengelola' => 'Siswa Pengelola',
    'guru'            => 'Guru',
    'orangtua'        => 'Orangtua',
    _                 => role,
  };

  String get genderLabel => switch (gender) {
    'L' => 'Laki-laki',
    'P' => 'Perempuan',
    _   => '—',
  };

  String get initials {
    final parts = name.trim().split(' ');
    if (parts.length >= 2) return '${parts[0][0]}${parts[1][0]}'.toUpperCase();
    return name.isNotEmpty ? name[0].toUpperCase() : '?';
  }

  static String? _normalizeUrl(String? url) {
    if (url == null || url.trim().isEmpty) return null;
    var u = url.trim();
    if (u.contains('36.93.15.146')) {
      u = u.replaceAll('https://36.93.15.146', 'https://sims.sman1-gianyar.sch.id')
           .replaceAll('http://36.93.15.146', 'https://sims.sman1-gianyar.sch.id');
    }
    if (u.contains('localhost')) {
      u = u.replaceAll('https://localhost', 'https://sims.sman1-gianyar.sch.id')
           .replaceAll('http://localhost', 'https://sims.sman1-gianyar.sch.id');
    }
    return u;
  }
}
