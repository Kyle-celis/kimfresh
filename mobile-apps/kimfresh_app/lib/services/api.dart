import 'dart:async';
import 'dart:convert';
import 'package:flutter/foundation.dart';
import 'package:http/http.dart' as http;

const String API = String.fromEnvironment('KIMFRESH_API', defaultValue: 'http://10.0.0.2/php-web/public/api');
const String PHP_API = String.fromEnvironment('KIMFRESH_PHP_API', defaultValue: 'http://10.0.0.2/php-web/public');

class ApiService {
  static const Duration _timeout = Duration(seconds: 15);
  static String? _token;

  static void setToken(String? token) => _token = token;
  static void clearToken() => _token = null;
  static String? get token => _token;

  static Map<String, String> get mediaHeaders => {
    if (_token != null) 'Authorization': 'Bearer $_token',
  };

  static Map<String, String> _authHeaders({bool json = false}) {
    return {
      'Accept': 'application/json',
      if (json) 'Content-Type': 'application/json',
      if (_token != null) 'Authorization': 'Bearer $_token',
    };
  }

  static Map<String, dynamic> _safeJson(http.Response res) {
    final body = res.body.trimLeft();
    if (body.isEmpty) {
      return {
        'success': false,
        'message': 'Empty response (HTTP ${res.statusCode})',
      };
    }
    if (!body.startsWith('{') && !body.startsWith('[')) {
      debugPrint('NON-JSON (HTTP ${res.statusCode}): ${res.body}');
      return {
        'success': false,
        'message': 'Server error (HTTP ${res.statusCode})',
      };
    }
    try {
      final decoded = jsonDecode(res.body);
      if (decoded is Map<String, dynamic>) return decoded;
      if (decoded is List) return {'success': true, 'data': decoded};
      return {'success': false, 'message': 'Unexpected response'};
    } catch (e) {
      return {'success': false, 'message': 'Bad JSON: $e'};
    }
  }

  static List<dynamic> _safeJsonList(http.Response res) {
    if (res.statusCode != 200) return [];
    final body = res.body.trimLeft();
    if (!body.startsWith('[')) return [];
    try {
      return jsonDecode(res.body) as List;
    } catch (e) {
      return [];
    }
  }

  // ---------- LOGIN (Handles both Driver & Retailer) ----------
  static Future<Map<String, dynamic>> login(
    String email,
    String password, {
    String? role,
  }) async {
    try {
      final res = await http
          .post(
            Uri.parse('$API/login.php'),
            headers: {'Content-Type': 'application/json'},
            body: jsonEncode({
              'email': email,
              'password': password,
              if (role != null) 'role': role,
            }),
          )
          .timeout(_timeout);

      final decoded = _safeJson(res);
      if (res.statusCode == 200 &&
          decoded['success'] == true &&
          decoded['token'] != null) {
        _token = decoded['token'].toString();
      }
      return decoded;
    } catch (e) {
      return {'success': false, 'message': 'Error: $e'};
    }
  }

  // ---------- DRIVER & RETAILER SIGNUP (Combined into one safe method) ----------
  static Future<Map<String, dynamic>> register(
    String name,
    String email,
    String password,
    String phone, {
    String? license,
    String? address,
    String? storeName,
    String? role,
    double? lat,
    double? lng,
  }) async {
    try {
      final res = await http
          .post(
            Uri.parse('$API/register.php'),
            headers: {'Content-Type': 'application/json'},
            body: jsonEncode({
              'name': name,
              'email': email,
              'password': password,
              'phone': phone,
              if (role != null) 'role': role,
              if (license != null) 'license_number': license,
              if (address != null) 'address': address,
              if (storeName != null) 'store_name': storeName,
              if (lat != null) 'lat': lat,
              if (lng != null) 'lng': lng,
            }),
          )
          .timeout(_timeout);
      return _safeJson(res);
    } catch (e) {
      return {'success': false, 'message': 'Error: $e'};
    }
  }

  // ---------- OTP VERIFICATION ----------
  static Future<Map<String, dynamic>> verifyOTP(
    int driverId,
    String otp,
  ) async {
    try {
      final res = await http
          .post(
            Uri.parse('$API/verify_otp.php'),
            headers: {'Content-Type': 'application/json'},
            body: jsonEncode({'driver_id': driverId, 'otp': otp}),
          )
          .timeout(_timeout);
      return _safeJson(res);
    } catch (e) {
      return {'success': false, 'message': 'Error: $e'};
    }
  }

  static Future<Map<String, dynamic>> verifyRetailerOTP(
    int retailerId,
    String otp,
  ) async {
    try {
      final res = await http
          .post(
            Uri.parse('$API/verify_retailer_otp.php'),
            headers: {'Content-Type': 'application/json'},
            body: jsonEncode({'retailer_id': retailerId, 'otp': otp}),
          )
          .timeout(_timeout);
      return _safeJson(res);
    } catch (e) {
      return {'success': false, 'message': 'Error: $e'};
    }
  }

  // ==========================================
  // DRIVER METHODS
  // ==========================================
  static Future<List<dynamic>> getDeliveries(int driverId) async {
    try {
      final res = await http
          .get(
            Uri.parse('$API/driver.php?driver_id=$driverId'),
            headers: _authHeaders(),
          )
          .timeout(_timeout);
      if (res.statusCode != 200) return [];
      final decoded = jsonDecode(res.body);
      if (decoded is List) return decoded;
      if (decoded is Map && decoded['data'] is List) return decoded['data'];
      return [];
    } catch (e) {
      return [];
    }
  }

  static Future<Map<String, dynamic>> updateDriverStatus(
    int driverId,
    String status, {
    String? orderPreference,
  }) async {
    try {
      final res = await http
          .post(
            Uri.parse('$API/driver_status.php'),
            headers: _authHeaders(json: true),
            body: jsonEncode({
              'driver_id': driverId,
              'status': status,
              if (orderPreference != null) 'order_preference': orderPreference,
            }),
          )
          .timeout(_timeout);
      return _safeJson(res);
    } catch (e) {
      return {'success': false, 'message': 'Network error: $e'};
    }
  }

  /// Saves only the driver's solo/group preference ('solo' or 'both').
  static Future<Map<String, dynamic>> updateOrderPreference(
    int driverId,
    String preference,
  ) async {
    try {
      final res = await http
          .post(
            Uri.parse('$API/driver_status.php'),
            headers: _authHeaders(json: true),
            body: jsonEncode({
              'driver_id': driverId,
              'order_preference': preference,
            }),
          )
          .timeout(_timeout);
      return _safeJson(res);
    } catch (e) {
      return {'success': false, 'message': 'Network error: $e'};
    }
  }

  static Future<Map<String, dynamic>> updateDeliveryStatus(
    int deliveryId,
    String status, {
    String? timestamp,
  }) async {
    try {
      final res = await http
          .put(
            Uri.parse(
              '$API/update_delivery_status.php?delivery_id=$deliveryId',
            ),
            headers: _authHeaders(json: true),
            body: jsonEncode({
              'delivery_status': status,
              if (timestamp != null) 'timestamp': timestamp, // ✅ Sends the time
            }),
          )
          .timeout(_timeout);
      return _safeJson(res);
    } catch (e) {
      return {'success': false, 'message': 'Error: $e'};
    }
  }

  static Future<Map<String, dynamic>> uploadDeliveryProof(
    int deliveryId,
    String photoPath,
  ) async {
    try {
      final request =
          http.MultipartRequest(
              'POST',
              Uri.parse('$API/upload_delivery_proof.php'),
            )
            ..fields['delivery_id'] = deliveryId.toString()
            ..files.add(await http.MultipartFile.fromPath('photo', photoPath));

      if (_token != null) request.headers['Authorization'] = 'Bearer $_token';

      final streamed = await request.send().timeout(
        const Duration(seconds: 60),
      );
      final res = await http.Response.fromStream(streamed);
      return _safeJson(res);
    } catch (e) {
      return {'success': false, 'message': 'Upload failed: $e'};
    }
  }

  static Future<bool> saveSensorData(
    int deliveryId,
    double temp,
    double hum,
    bool alert, {
    DateTime? readingTimestamp,
    String? dedupKey,
  }) async {
    try {
      final res = await http
          .post(
            Uri.parse('$API/sensor.php'),
            headers: _authHeaders(json: true),
            body: jsonEncode({
              'delivery_id': deliveryId,
              'temperature': temp,
              'humidity': hum,
              'is_alert': alert,
              if (readingTimestamp != null)
                'reading_timestamp': _sqlDateTime(readingTimestamp),
              if (dedupKey != null) 'dedup_key': dedupKey,
            }),
          )
          .timeout(_timeout);
      return res.statusCode >= 200 && res.statusCode < 300;
    } catch (e) {
      return false;
    }
  }

  static String _sqlDateTime(DateTime value) {
    final local = value.toLocal();
    String two(int n) => n.toString().padLeft(2, '0');
    return '${local.year}-${two(local.month)}-${two(local.day)} '
        '${two(local.hour)}:${two(local.minute)}:${two(local.second)}';
  }

  static Future<bool> saveDriverLocation(
    int orderId,
    int driverId,
    double lat,
    double lng,
  ) async {
    try {
      final res = await http
          .post(
            Uri.parse('$API/save_driver_location.php'),
            headers: _authHeaders(json: true),
            body: jsonEncode({
              'order_id': orderId,
              'driver_id': driverId,
              'lat': lat,
              'lng': lng,
            }),
          )
          .timeout(_timeout);
      if (res.statusCode < 200 || res.statusCode >= 300) {
        debugPrint(
          '❌ saveDriverLocation failed: ${res.statusCode} ${res.body}',
        );
        return false;
      }
      final decoded = _safeJson(res);
      return decoded['success'] == true;
    } catch (e) {
      debugPrint('❌ saveDriverLocation exception: $e');
      return false;
    }
  }

  static Future<List<dynamic>> getSensorHistory(int driverId) async {
    try {
      final res = await http
          .get(
            Uri.parse('$API/sensor_history.php?driver_id=$driverId'),
            headers: _authHeaders(),
          )
          .timeout(_timeout);
      return _safeJsonList(res);
    } catch (e) {
      return [];
    }
  }

  static Future<Map<String, dynamic>> getDriverProfile(int driverId) async {
    try {
      final res = await http
          .get(
            Uri.parse('$API/driver_profile.php?driver_id=$driverId'),
            headers: _authHeaders(),
          )
          .timeout(_timeout);
      return _safeJson(res);
    } catch (e) {
      return {'success': false, 'message': 'Error: $e'};
    }
  }

  static Future<Map<String, dynamic>> updateDriverProfile(
    int driverId,
    String name,
    String phone,
    String license,
  ) async {
    try {
      final res = await http
          .put(
            Uri.parse('$API/driver_profile.php?driver_id=$driverId'),
            headers: _authHeaders(json: true),
            body: jsonEncode({
              'name': name,
              'phone': phone,
              'license_number': license,
            }),
          )
          .timeout(_timeout);
      return _safeJson(res);
    } catch (e) {
      return {'success': false, 'message': 'Error: $e'};
    }
  }

  // ==========================================
  // RETAILER METHODS
  // ==========================================
  static Future<List<dynamic>> getProducts() async {
    try {
      final res = await http
          .get(Uri.parse('$API/api_products.php'), headers: _authHeaders())
          .timeout(_timeout);
      if (res.statusCode == 200) {
        final data = jsonDecode(res.body);
        return data is List ? data : (data['products'] ?? []);
      }
      return [];
    } catch (e) {
      return [];
    }
  }

  static Future<Map<String, dynamic>> placeOrder(
    int retailerId,
    List<Map<String, dynamic>> items, {
    double? lat,
    double? lng,
    String paymentMethod = 'cash_on_hand',
  }) async {
    try {
      final res = await http
          .post(
            Uri.parse('$API/api_orders.php'),
            headers: _authHeaders(json: true),
            body: jsonEncode({
              'retailer_id': retailerId,
              'items': items,
              'payment_method': paymentMethod,
              if (lat != null) 'retailer_lat': lat,
              if (lng != null) 'retailer_lng': lng,
            }),
          )
          .timeout(_timeout);
      return _safeJson(res);
    } catch (e) {
      return {'success': false, 'message': 'Error: $e'};
    }
  }

  static Future<List<dynamic>> getOrders(int retailerId) async {
    try {
      final res = await http
          .get(
            Uri.parse('$API/view_order.php?retailer_id=$retailerId'),
            headers: _authHeaders(),
          )
          .timeout(_timeout);
      if (res.statusCode == 200) {
        final data = jsonDecode(res.body);
        return data is List ? data : (data['orders'] ?? []);
      }
      return [];
    } catch (e) {
      return [];
    }
  }

  static Future<List<dynamic>> getOrderSensorHistory(
    int orderId,
    int retailerId,
  ) async {
    try {
      final res = await http
          .get(
            Uri.parse(
              '$API/order_sensor_history.php?order_id=$orderId&retailer_id=$retailerId',
            ),
            headers: _authHeaders(),
          )
          .timeout(_timeout);
      return _safeJsonList(res);
    } catch (e) {
      return [];
    }
  }

  static Future<Map<String, dynamic>> getStoreStatus() async {
    try {
      final res = await http
          .get(
            Uri.parse('$API/api_products.php?action=store_status'),
            headers: _authHeaders(),
          )
          .timeout(_timeout);
      return res.statusCode == 200
          ? _safeJson(res)
          : {'is_open': true, 'message': ''};
    } catch (e) {
      return {'is_open': true, 'message': ''};
    }
  }

  static Future<Map<String, dynamic>> getRetailerProfile(int retailerId) async {
    try {
      final res = await http
          .get(
            Uri.parse('$API/profile.php?id=$retailerId'),
            headers: _authHeaders(),
          )
          .timeout(_timeout);
      return res.statusCode == 200 ? _safeJson(res) : {'success': false};
    } catch (e) {
      return {'success': false, 'message': 'Error: $e'};
    }
  }

  static Future<Map<String, dynamic>> updateRetailerProfile(
    int retailerId,
    String name,
    String phone,
    String address, {
    String? storeName,
  }) async {
    try {
      final res = await http
          .put(
            Uri.parse('$API/profile.php?id=$retailerId'),
            headers: _authHeaders(json: true),
            body: jsonEncode({
              'name': name,
              'phone': phone,
              if (storeName != null) 'store_name': storeName,
              'address': address,
            }),
          )
          .timeout(_timeout);
      return _safeJson(res);
    } catch (e) {
      return {'success': false, 'message': 'Error: $e'};
    }
  }

  static Future<bool> saveRetailerGPS(
    int retailerId,
    double lat,
    double lng,
  ) async {
    try {
      final res = await http
          .post(
            Uri.parse('$API/update_retailer_location.php'),
            headers: _authHeaders(json: true),
            body: jsonEncode({
              'retailer_id': retailerId,
              'lat': lat,
              'lng': lng,
            }),
          )
          .timeout(_timeout);
      final data = _safeJson(res);
      return data['success'] == true;
    } catch (e) {
      return false;
    }
  }

  static Future<Map<String, dynamic>> cancelOrder(int orderId) async {
    try {
      final res = await http
          .post(
            Uri.parse('$API/cancel_order.php'),
            headers: _authHeaders(json: true),
            body: jsonEncode({'order_id': orderId}),
          )
          .timeout(_timeout);
      return _safeJson(res);
    } catch (e) {
      return {'success': false, 'message': 'Error: $e'};
    }
  }

  // ==========================================
  // SHARED METHODS (Forgot Password / Tracking)
  // ==========================================
  static Future<Map<String, dynamic>> forgotPassword(
    String email, {
    String? role,
  }) async {
    try {
      final res = await http
          .post(
            Uri.parse('$API/forgot_password.php'),
            headers: {'Content-Type': 'application/json'},
            body: jsonEncode({'email': email, if (role != null) 'role': role}),
          )
          .timeout(_timeout);
      return _safeJson(res);
    } catch (e) {
      return {'success': false, 'message': 'Network error: $e'};
    }
  }

  static Future<Map<String, dynamic>> resetPassword(
    String email,
    String otp,
    String newPassword, {
    String? role,
  }) async {
    try {
      final res = await http
          .post(
            Uri.parse('$API/reset_password.php'),
            headers: {'Content-Type': 'application/json'},
            body: jsonEncode({
              'email': email,
              'otp': otp,
              'new_password': newPassword,
              if (role != null) 'role': role,
            }),
          )
          .timeout(_timeout);
      return _safeJson(res);
    } catch (e) {
      return {'success': false, 'message': 'Network error: $e'};
    }
  }

  static Future<Map<String, dynamic>> getRoadRoute(
    double startLat,
    double startLng,
    double endLat,
    double endLng,
  ) async {
    try {
      final res = await http
          .get(
            Uri.parse(
              '$API/route.php?start_lat=$startLat&start_lng=$startLng'
              '&end_lat=$endLat&end_lng=$endLng',
            ),
            headers: _authHeaders(),
          )
          .timeout(_timeout);
      if (res.statusCode != 200) return {};
      final decoded = _safeJson(res);
      final raw = decoded['coordinates'];
      if (raw is! List) return {};
      final points = <Map<String, double>>[];
      for (final pair in raw) {
        if (pair is List && pair.length >= 2) {
          final lng = double.tryParse(pair[0].toString());
          final lat = double.tryParse(pair[1].toString());
          if (lat != null && lng != null) {
            points.add({'lat': lat, 'lng': lng});
          }
        }
      }
      return {
        'coordinates': points,
        'distance': decoded['distance'],
        'duration': decoded['duration'],
      };
    } catch (e) {
      return {};
    }
  }

  static Future<Map<String, dynamic>?> getDriverLocation(int orderId) async {
    try {
      final res = await http
          .get(
            Uri.parse('$PHP_API/track?order_id=$orderId'),
            headers: _authHeaders(),
          )
          .timeout(_timeout);
      if (res.statusCode != 200) return null;
      final decoded = _safeJson(res);
      if (decoded['success'] == true) {
        double? toD(dynamic v) => (v is num) ? v.toDouble() : null;
        return {
          'driver_lat': toD(decoded['driver_lat']),
          'driver_lng': toD(decoded['driver_lng']),
          'retailer_lat': toD(decoded['retailer_lat']),
          'retailer_lng': toD(decoded['retailer_lng']),
          'retailer_name': decoded['retailer_name'],
          'retailer_address': decoded['retailer_address'],
          'order_status': decoded['order_status'],
        };
      }
      return null;
    } catch (e) {
      return null;
    }
  }
}
