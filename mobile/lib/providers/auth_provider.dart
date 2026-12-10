import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import '../models/user.dart';
import '../services/auth_service.dart';
import '../services/api_client.dart';
import '../services/push_notification_service.dart';

enum AuthState { unknown, authenticated, unauthenticated }

class AuthProvider extends ChangeNotifier {
  AuthState _state = AuthState.unknown;
  User?     _user;
  String?   _error;
  bool      _isLoading = false;

  AuthProvider() {
    ApiClient.onSessionRevoked = _handleRemoteLogout;
  }

  void _handleRemoteLogout() {
    if (_state != AuthState.unauthenticated) {
      _user  = null;
      _state = AuthState.unauthenticated;
      _error = 'Sesi berakhir karena akun Anda login di perangkat lain.';
      PushNotificationService.navigatorKey.currentState?.popUntil((r) => r.isFirst);
      notifyListeners();
    }
  }

  AuthState get state     => _state;
  User?     get user      => _user;
  String?   get error     => _error;
  bool      get isLoading => _isLoading;
  bool      get isLoggedIn => _state == AuthState.authenticated;

  // ─── Init ─────────────────────────────────────────────────────────────────

  /// Dipanggil saat app pertama kali dibuka.
  Future<void> checkAuth() async {
    final loggedIn = await AuthService.isLoggedIn();
    if (!loggedIn) {
      _state = AuthState.unauthenticated;
      notifyListeners();
      return;
    }

    try {
      _user  = await AuthService.fetchMe();
      _state = AuthState.authenticated;
      PushNotificationService.registerToken();
    } catch (e) {
      final status = e is DioException ? e.response?.statusCode : null;
      final data = e is DioException ? e.response?.data : null;
      final code = data is Map ? data['code']?.toString() : null;
      if (status == 401 || code == 'DEVICE_REPLACED' || code == 'DEVICE_MISMATCH') {
        // Token expired/invalid atau login di perangkat lain → hapus semua dan paksa login ulang
        await ApiClient.clearAuth();
        _user  = null;
        _state = AuthState.unauthenticated;
      } else {
        // Network error / server unreachable → pakai data user dari cache lokal
        final cached = await AuthService.loadCachedUser();
        if (cached != null) {
          _user  = cached;
          _state = AuthState.authenticated;
          PushNotificationService.registerToken();
        } else {
          _state = AuthState.unauthenticated;
        }
      }
    }
    notifyListeners();
  }

  // ─── Login ────────────────────────────────────────────────────────────────

  Future<bool> login(String loginInput, String password) async {
    _isLoading = true;
    _error     = null;
    notifyListeners();

    try {
      _user  = await AuthService.login(loginInput, password);
      _state = AuthState.authenticated;
      PushNotificationService.registerToken();
      return true;
    } catch (e) {
      _error = ApiClient.extractError(e);
      return false;
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  // ─── Update user ─────────────────────────────────────────────────────────

  void updateUser(User updated) {
    _user = updated;
    notifyListeners();
  }

  /// Segarkan profil user secara diam-diam (mis. saat pull-to-refresh dashboard).
  Future<void> refreshMe() async {
    try {
      final fresh = await AuthService.fetchMe();
      _user = fresh;
      notifyListeners();
    } catch (_) {}
  }

  // ─── Logout ───────────────────────────────────────────────────────────────

  Future<void> logout() async {
    try {
      await PushNotificationService.unregisterToken();
    } catch (_) {}
    await AuthService.logout();
    _user  = null;
    _state = AuthState.unauthenticated;
    _error = null;
    notifyListeners();
  }
}
