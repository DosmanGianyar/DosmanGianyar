import 'package:flutter/material.dart';
import '../models/user.dart';

class OrganizationInlineChips extends StatelessWidget {
  final List<OrganizationMembership> organizations;
  final bool isTeacher;

  const OrganizationInlineChips({
    super.key,
    required this.organizations,
    this.isTeacher = false,
  });

  @override
  Widget build(BuildContext context) {
    if (organizations.isEmpty) return const SizedBox.shrink();

    return Padding(
      padding: const EdgeInsets.only(top: 8),
      child: Wrap(
        spacing: 6,
        runSpacing: 6,
        children: organizations.map((org) {
          final isMpk = org.isMpk;
          final hasUnitName = org.position.toUpperCase().contains(org.name.toUpperCase());
          final label = hasUnitName ? org.position : '${org.position} ${org.name}';

          return Container(
            padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
            decoration: BoxDecoration(
              gradient: LinearGradient(
                colors: isMpk
                    ? const [Color(0xFF431407), Color(0xFF7C2D12)]
                    : const [Color(0xFF0B1F4B), Color(0xFF173B82)],
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
              ),
              borderRadius: BorderRadius.circular(20),
              border: Border.all(color: const Color(0xFFD4AF37), width: 1),
              boxShadow: const [
                BoxShadow(
                  color: Color(0x1FD4AF37),
                  blurRadius: 6,
                  offset: Offset(0, 2),
                ),
              ],
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(
                  isTeacher
                      ? Icons.verified_user_rounded
                      : Icons.workspace_premium_rounded,
                  size: 13,
                  color: const Color(0xFFFDE68A),
                ),
                const SizedBox(width: 5),
                Flexible(
                  child: Text(
                    label,
                    style: const TextStyle(
                      fontSize: 11,
                      fontWeight: FontWeight.w700,
                      color: Color(0xFFFEF3C7),
                      letterSpacing: 0.2,
                    ),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
              ],
            ),
          );
        }).toList(),
      ),
    );
  }
}

class OrganizationHonorBanner extends StatelessWidget {
  final User user;
  final void Function(OrganizationMembership org)? onTapOrganization;
  final Widget? footerWidget;

  const OrganizationHonorBanner({
    super.key,
    required this.user,
    this.onTapOrganization,
    this.footerWidget,
  });

  @override
  Widget build(BuildContext context) {
    final orgs = user.organizations;
    if (orgs.isEmpty) return const SizedBox.shrink();

    final isTeacher = !user.isSiswa;
    final String headerTag;
    if (orgs.length == 1) {
      final only = orgs.first;
      if (isTeacher) {
        headerTag = only.position.toUpperCase();
      } else if (only.role == 'ketua' ||
          only.position.toLowerCase().contains('ketua umum')) {
        headerTag = only.position.toUpperCase().contains(only.name.toUpperCase())
            ? only.position.toUpperCase()
            : 'KETUA UMUM ${only.name.toUpperCase()}';
      } else {
        headerTag = 'PENGURUS RESMI ${only.name.toUpperCase()}';
      }
    } else {
      headerTag = isTeacher
          ? 'PEMBINA RESMI OSIS & MPK'
          : 'PENGURUS RESMI OSIS & MPK';
    }

    return Container(
      decoration: BoxDecoration(
        gradient: const LinearGradient(
          colors: [
            Color(0xFF071636),
            Color(0xFF0E2A63),
            Color(0xFF173E8C),
          ],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: const Color(0xFFD4AF37), width: 1.25),
        boxShadow: const [
          BoxShadow(
            color: Color(0x280B1F4B),
            blurRadius: 12,
            offset: Offset(0, 5),
          ),
        ],
      ),
      clipBehavior: Clip.antiAlias,
      child: Stack(
        children: [
          Positioned(
            right: -18,
            top: -18,
            child: Icon(
              isTeacher
                  ? Icons.shield_outlined
                  : Icons.workspace_premium_outlined,
              size: 120,
              color: const Color(0x14FDE68A),
            ),
          ),
          Padding(
            padding: const EdgeInsets.all(14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                // Gold Crest Ribbon
                Row(
                  children: [
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 8,
                        vertical: 3.5,
                      ),
                      decoration: BoxDecoration(
                        gradient: const LinearGradient(
                          colors: [Color(0xFFF59E0B), Color(0xFFD97706)],
                        ),
                        borderRadius: BorderRadius.circular(20),
                      ),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Icon(
                            isTeacher
                                ? Icons.verified_rounded
                                : Icons.workspace_premium_rounded,
                            size: 12,
                            color: const Color(0xFF071636),
                          ),
                          const SizedBox(width: 4),
                          Text(
                            headerTag,
                            style: const TextStyle(
                              fontSize: 9.5,
                              fontWeight: FontWeight.w800,
                              color: Color(0xFF071636),
                              letterSpacing: 0.5,
                            ),
                          ),
                        ],
                      ),
                    ),
                    const Spacer(),
                    Text(
                      (orgs.first.period != null && orgs.first.period!.isNotEmpty)
                          ? 'Masa Bakti ${orgs.first.period}'
                          : 'SMA Negeri 1 Gianyar',
                      style: const TextStyle(
                        fontSize: 10.5,
                        fontWeight: FontWeight.w600,
                        color: Color(0xFFBFDBFE),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 12),

                // Membership cards inside the banner
                ...List.generate(orgs.length, (index) {
                  final org = orgs[index];
                  return Padding(
                    padding: EdgeInsets.only(
                      bottom: index < orgs.length - 1 ? 10 : 0,
                    ),
                    child: _OrganizationHonorItem(
                      org: org,
                      user: user,
                      isTeacher: isTeacher,
                      onTap: onTapOrganization != null
                          ? () => onTapOrganization!(org)
                          : null,
                    ),
                  );
                }),

                if (footerWidget != null) ...[
                  const SizedBox(height: 10),
                  footerWidget!,
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _OrganizationHonorItem extends StatelessWidget {
  final OrganizationMembership org;
  final User user;
  final bool isTeacher;
  final VoidCallback? onTap;

  const _OrganizationHonorItem({
    required this.org,
    required this.user,
    required this.isTeacher,
    this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    final isMpk = org.isMpk;
    final unitBadgeColors = isMpk
        ? const [Color(0xFF9A3412), Color(0xFFEA580C)]
        : const [Color(0xFF1D4ED8), Color(0xFF2563EB)];

    return Material(
      color: Colors.transparent,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(11),
        child: Container(
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(
            color: const Color(0x1FFFFFFF),
            borderRadius: BorderRadius.circular(11),
            border: Border.all(color: const Color(0x4DFDE68A)),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.center,
                children: [
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 9,
                      vertical: 4,
                    ),
                    decoration: BoxDecoration(
                      gradient: LinearGradient(colors: unitBadgeColors),
                      borderRadius: BorderRadius.circular(7),
                      border: Border.all(
                        color: const Color(0x80FFFFFF),
                        width: 0.8,
                      ),
                    ),
                    child: Text(
                      org.name,
                      style: const TextStyle(
                        fontSize: 11,
                        fontWeight: FontWeight.w900,
                        color: Colors.white,
                        letterSpacing: 0.6,
                      ),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      org.fullName,
                      style: const TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: Color(0xFFE0ECFF),
                      ),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                  if (onTap != null)
                    const Icon(
                      Icons.arrow_forward_ios_rounded,
                      size: 13,
                      color: Color(0xFFFDE68A),
                    ),
                ],
              ),
              const SizedBox(height: 10),
              // Jabatan highlight box
              Container(
                width: double.infinity,
                padding: const EdgeInsets.symmetric(
                  horizontal: 11,
                  vertical: 8,
                ),
                decoration: BoxDecoration(
                  color: const Color(0xFF06122B),
                  borderRadius: BorderRadius.circular(8),
                  border: Border.all(color: const Color(0x80D4AF37)),
                ),
                child: Row(
                  children: [
                    const Icon(
                      Icons.military_tech_rounded,
                      size: 18,
                      color: Color(0xFFFBBF24),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            isTeacher
                                ? 'AMANAH JABATAN ${org.name}'
                                : 'JABATAN RESMI ${org.name}',
                            style: const TextStyle(
                              fontSize: 9,
                              fontWeight: FontWeight.w700,
                              color: Color(0xFFFCD34D),
                              letterSpacing: 0.7,
                            ),
                          ),
                          const SizedBox(height: 1),
                          Text(
                            org.position,
                            style: const TextStyle(
                              fontSize: 14.5,
                              fontWeight: FontWeight.w800,
                              color: Colors.white,
                              height: 1.2,
                            ),
                          ),
                          if (org.division != null && org.division!.trim().isNotEmpty) ...[
                            const SizedBox(height: 3),
                            Text(
                              org.division!.trim(),
                              style: const TextStyle(
                                fontSize: 11,
                                fontWeight: FontWeight.w600,
                                color: Color(0xFFDBEAFE),
                                height: 1.25,
                              ),
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                            ),
                          ],
                        ],
                      ),
                    ),
                    if (org.canManageContent)
                      Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 7,
                          vertical: 3,
                        ),
                        decoration: BoxDecoration(
                          color: const Color(0x2E34D399),
                          borderRadius: BorderRadius.circular(6),
                          border: Border.all(color: const Color(0x8034D399)),
                        ),
                        child: const Text(
                          'Pengelola Konten',
                          style: TextStyle(
                            fontSize: 9.5,
                            fontWeight: FontWeight.w700,
                            color: Color(0xFFA7F3D0),
                          ),
                        ),
                      ),
                  ],
                ),
              ),
              const SizedBox(height: 8),
              Row(
                children: [
                  Expanded(
                    child: Text(
                      isTeacher
                          ? (org.membersCount != null
                              ? '${org.membersCount} pengurus aktif terdaftar · Ketuk untuk kelola'
                              : 'Ketuk untuk kelola kegiatan & anggota')
                          : (org.pembinaNames != null &&
                                  org.pembinaNames!.isNotEmpty
                              ? 'Pembina: ${org.pembinaNames}'
                              : '${user.name}${user.className != null ? ' · ${user.className}' : ''}'),
                      style: const TextStyle(
                        fontSize: 11,
                        fontWeight: FontWeight.w500,
                        color: Color(0xFFBFDBFE),
                      ),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}
