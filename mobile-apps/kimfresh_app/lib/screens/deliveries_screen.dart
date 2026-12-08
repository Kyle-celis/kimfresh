import 'dart:async';
import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_blue_plus/flutter_blue_plus.dart';
import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:fl_chart/fl_chart.dart';
import '../services/api.dart';
import '../services/ble_service.dart';
import 'package:geolocator/geolocator.dart';
import '../services/foreground_service.dart';
import '../services/retry_queue.dart';
import '../theme/app_theme.dart';
import 'package:permission_handler/permission_handler.dart';
import 'package:flutter_ringtone_player/flutter_ringtone_player.dart';
import 'package:image_picker/image_picker.dart';
import 'sensor_history_screen.dart';
import 'profile_screen.dart';
import 'delivery_history_screen.dart';
import 'driver_map_screen.dart';

class _T {
  static const brand = AppColors.brand;
  static const bg = AppColors.canvas;
  static const surface = AppColors.surface;
  static const border = AppColors.border;
  static const text = AppColors.textPrimary;
  static const muted = AppColors.textSecondary;
  static const success = AppColors.success;
  static const error = AppColors.danger;
  static const warning = AppColors.warning;

  static const rSm = AppColors.rSm;
  static const rMd = AppColors.rMd;
  static const rLg = AppColors.rLg;
  static const sXs = AppColors.sXs;
  static const sSm = AppColors.sSm;
  static const sMd = AppColors.sMd;
  static const sLg = AppColors.sLg;
}

class DeliveriesScreen extends StatefulWidget {
  final int driverId;
  final String driverName;

  const DeliveriesScreen({
    super.key,
    required this.driverId,
    required this.driverName,
  });

  @override
  State<DeliveriesScreen> createState() => _DeliveriesScreenState();
}

class _DeliveriesScreenState extends State<DeliveriesScreen> {
  List<dynamic> deliveries = [];
  int? currentDeliveryId;
  Timer? _directGpsTimer;
  Timer? _idleLocationTimer;

  final BleService ble = BleService.instance;

  String bleStatus = 'Not connected';
  double? currentTemp;
  double? currentHum;
  bool tempAlert = false;
  String currentAlertLevel = 'safe';

  // Graph state
  List<double> _tempHistory = [];
  List<double> _humHistory = [];
  final int _maxHistoryLength = 20;

  String _lastAlertLevel = 'safe';
  DateTime _lastBeepTime = DateTime(0);

  Timer? _refreshTimer;
  Timer? _bannerTimer;
  List<dynamic> _previousDeliveries = [];
  String _bannerMessage = '';
  Color _bannerColor = _T.warning;

  DateTime _lastFgUpdate = DateTime(0);
  bool _isFetchingDeliveries = false;

  int? _gpsOrderId;
  int? _justDeliveredOrderId;
  int? _updatingDeliveryId;
  final Map<int, String> _optimisticStatus = {};

  late final RetryQueue _gpsQueue;
  late final RetryQueue _sensorQueue;
  StreamSubscription<List<ConnectivityResult>>? _connectivitySub;
  StreamSubscription? _bleSub;

  final List<Map<String, dynamic>> _pendingStoredReadings = [];
  bool _storedSyncActive = false;
  bool _flushingStoredReadings = false;

  @override
  void initState() {
    super.initState();
    _initializeApp();
  }

  Future<void> _initializeApp() async {
    ForegroundService.init();
    _initQueues();
    _requestPermissions();
    loadDeliveries();
    initBle();

    _refreshTimer = Timer.periodic(const Duration(seconds: 10), (_) {
      if (mounted && !_isFetchingDeliveries) loadDeliveries();
      _gpsQueue.flush();
      _sensorQueue.flush();
    });

    _directGpsTimer?.cancel();
    _directGpsTimer = Timer.periodic(const Duration(seconds: 10), (
      timer,
    ) async {
      if (_gpsOrderId == null) return;
      try {
        final pos = await Geolocator.getCurrentPosition(
          desiredAccuracy: LocationAccuracy.high,
        );
        await ApiService.saveDriverLocation(
          _gpsOrderId!,
          widget.driverId,
          pos.latitude,
          pos.longitude,
        );
      } catch (e) {
        debugPrint('📡 DIRECT GPS error: $e');
      }
    });

    // Report the driver's position even while idle so the server can rank
    // available drivers by proximity when auto-assigning an order.
    _idleLocationTimer?.cancel();
    _idleLocationTimer = Timer.periodic(const Duration(seconds: 60), (
      timer,
    ) async {
      if (_gpsOrderId != null) return;
      try {
        final pos = await Geolocator.getCurrentPosition(
          desiredAccuracy: LocationAccuracy.low,
        );
        await ApiService.saveDriverLocation(
          0,
          widget.driverId,
          pos.latitude,
          pos.longitude,
        );
      } catch (e) {
        debugPrint('📡 Idle GPS heartbeat error: $e');
      }
    });

    _connectivitySub = Connectivity().onConnectivityChanged.listen((results) {
      final online = results.any((r) => r != ConnectivityResult.none);
      if (online) {
        _gpsQueue.flush();
        _sensorQueue.flush();
      }
    });
  }

  void _initQueues() {
    _gpsQueue = RetryQueue(
      name: 'gps',
      send: (item) async => await ApiService.saveDriverLocation(
        item['order_id'] as int,
        widget.driverId,
        (item['lat'] as num).toDouble(),
        (item['lng'] as num).toDouble(),
      ),
    );
    _sensorQueue = RetryQueue(
      name: 'sensor',
      send: (item) async => await ApiService.saveSensorData(
        item['delivery_id'] as int,
        (item['temperature'] as num).toDouble(),
        (item['humidity'] as num).toDouble(),
        item['is_alert'] == true,
        readingTimestamp: item['reading_timestamp'] is String
            ? DateTime.tryParse(item['reading_timestamp'] as String)
            : null,
        dedupKey: item['dedup_key']?.toString(),
      ),
    );
    unawaited(_gpsQueue.init());
    unawaited(_sensorQueue.init());
  }

  Future<void> _requestPermissions() async {
    final statuses = await [
      Permission.bluetoothScan,
      Permission.bluetoothConnect,
      Permission.locationWhenInUse,
      Permission.notification,
    ].request();

    if (statuses[Permission.bluetoothScan] != PermissionStatus.granted) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text(
              'Bluetooth permission is required to connect to the sensor.',
            ),
            backgroundColor: Colors.red,
          ),
        );
      }
    }
  }

  @override
  void dispose() {
    _refreshTimer?.cancel();
    _bannerTimer?.cancel();
    _idleLocationTimer?.cancel();
    _stopGpsUpdates();
    _connectivitySub?.cancel();
    _bleSub?.cancel();
    _gpsQueue.dispose();
    _sensorQueue.dispose();
    _stopAlarm();
    super.dispose();
  }

  void _startGpsUpdates(int orderId) {
    if (_gpsOrderId == orderId) return;
    _gpsOrderId = orderId;
    ForegroundService.start().then((_) {
      ForegroundService.setActiveOrder(orderId);
    });
  }

  void _stopGpsUpdates() {
    _gpsOrderId = null;
    ForegroundService.setActiveOrder(0);
  }

  void _syncGpsWithDeliveries(List<dynamic> activeData) {
    Map<String, dynamic>? active;
    for (var item in activeData) {
      if (item is Map) {
        final status = (item['delivery_status'] ?? '').toString();
        if (status == 'picked_up' || status == 'in_transit') {
          active = Map<String, dynamic>.from(item);
          break;
        }
      }
    }

    if (active == null) {
      _directGpsTimer?.cancel();
      _stopGpsUpdates();
      return;
    }

    final orderId = _parseInt(active['order_id']);
    if (orderId != null) {
      _startGpsUpdates(orderId);
    }
  }

  void initBle() {
    try {
      _bleSub = ble.readingStream.listen((data) {
        if (data['type'] == 'disconnected') {
          if (mounted) setState(() => bleStatus = 'Not connected');
          return;
        }
        if (data['type'] == 'connected') {
          if (mounted) setState(() => bleStatus = 'Connected');
          return;
        }

        if (data['type'] == 'sync_begin') {
          _storedSyncActive = true;
          _pendingStoredReadings.clear();
          debugPrint('BLE sync: ${data['count']} stored readings incoming');
          return;
        }

        if (data['type'] == 'stored') {
          if (!_storedSyncActive) return;
          _pendingStoredReadings.add(Map<String, dynamic>.from(data));
          return;
        }

        if (data['type'] == 'sync_end') {
          _storedSyncActive = false;
          unawaited(_flushPendingStoredReadings());
          return;
        }

        if (data['type'] == 'live') {
          if (!mounted) return;
          final alertLevel = data['alert_level'] ?? 'safe';
          final newTemp = (data['temperature'] as num?)?.toDouble() ?? 0.0;
          final newHum = (data['humidity'] as num?)?.toDouble() ?? 0.0;

          setState(() {
            currentTemp = newTemp;
            currentHum = newHum;
            currentAlertLevel = alertLevel;
            tempAlert = alertLevel != 'safe';

            _tempHistory.add(newTemp);
            _humHistory.add(newHum);
            if (_tempHistory.length > _maxHistoryLength)
              _tempHistory.removeAt(0);
            if (_humHistory.length > _maxHistoryLength) _humHistory.removeAt(0);
          });

          if (alertLevel != 'safe' && alertLevel != _lastAlertLevel) {
            _lastAlertLevel = alertLevel;
            _playAlarm(alertLevel);
          } else if (alertLevel == 'safe') {
            _lastAlertLevel = 'safe';
            _stopAlarm();
          }

          if (currentTemp != null && currentHum != null) {
            if (DateTime.now().difference(_lastFgUpdate) >
                const Duration(seconds: 5)) {
              _lastFgUpdate = DateTime.now();
              ForegroundService.updateTemp(
                currentTemp!,
                currentHum!,
                alert: tempAlert,
              );
            }

            final activeDeliveries = deliveries.where((d) {
              if (d is! Map) return false;
              final status = _effectiveStatus(Map<String, dynamic>.from(d));
              return status == 'picked_up' || status == 'in_transit';
            }).toList();

            for (var delivery in activeDeliveries) {
              final dId = _parseInt(delivery['delivery_id']);
              if (dId != null) {
                _sensorQueue.enqueue({
                  'delivery_id': dId,
                  'temperature': currentTemp!,
                  'humidity': currentHum!,
                  'is_alert': tempAlert,
                  'dedup_key':
                      'sensor:$dId:${DateTime.now().millisecondsSinceEpoch ~/ 5000}',
                });
              }
            }
          }
        }
      });
    } catch (e) {
      debugPrint('BLE Error: $e');
    }
  }

  int? _deliveryIdForStoredSync() {
    for (final delivery in deliveries) {
      if (delivery is! Map) continue;
      final card = Map<String, dynamic>.from(delivery);
      final status = _effectiveStatus(card);
      if (status == 'picked_up' || status == 'in_transit') {
        return _parseInt(card['delivery_id']);
      }
    }
    return currentDeliveryId;
  }

  Future<void> _flushPendingStoredReadings() async {
    if (_flushingStoredReadings) return;
    _flushingStoredReadings = true;

    try {
      if (_pendingStoredReadings.isEmpty) {
        await ble.ackStoredSync();
        return;
      }

      final fallbackDeliveryId = _deliveryIdForStoredSync();
      final records = List<Map<String, dynamic>>.from(_pendingStoredReadings);
      _pendingStoredReadings.clear();

      final latestSeqBySession = <int, int>{};
      for (final record in records) {
        final session = (record['session'] as num?)?.toInt() ?? 0;
        final seq = (record['seq'] as num?)?.toInt() ?? 0;
        if (seq > (latestSeqBySession[session] ?? 0)) {
          latestSeqBySession[session] = seq;
        }
      }

      final now = DateTime.now();
      final items = <Map<String, dynamic>>[];
      final unassigned = <Map<String, dynamic>>[];
      for (final record in records) {
        final storedDeliveryId = (record['delivery_id'] as num?)?.toInt() ?? 0;
        final deliveryId = storedDeliveryId > 0
            ? storedDeliveryId
            : fallbackDeliveryId;
        if (deliveryId == null) {
          unassigned.add(record);
          continue;
        }

        final session = (record['session'] as num?)?.toInt() ?? 0;
        final epoch = (record['epoch'] as num?)?.toInt() ?? 0;
        final seq = (record['seq'] as num?)?.toInt() ?? 0;
        final DateTime timestamp;
        if (epoch > 0) {
          timestamp = DateTime.fromMillisecondsSinceEpoch(epoch * 1000);
        } else {
          final latestSeq = latestSeqBySession[session] ?? seq;
          final steps = latestSeq > seq ? latestSeq - seq : 0;
          timestamp = now.subtract(Duration(seconds: steps * 20));
        }

        items.add({
          'delivery_id': deliveryId,
          'temperature': (record['temperature'] as num).toDouble(),
          'humidity': (record['humidity'] as num).toDouble(),
          'is_alert': record['is_alert'] == true,
          'reading_timestamp': timestamp.toIso8601String(),
          'dedup_key': 'ble:${record['session']}:${record['seq']}:$deliveryId',
        });
      }

      _pendingStoredReadings.addAll(unassigned);
      if (items.isEmpty) {
        debugPrint('BLE sync: waiting for a delivery before saving readings');
        return;
      }

      await _sensorQueue.enqueueAll(items);
      if (unassigned.isEmpty) {
        await ble.ackStoredSync();
      }

      if (mounted) {
        _showBanner(
          '${items.length} stored sensor reading${items.length == 1 ? '' : 's'} synchronized',
          _T.success,
        );
      }
    } finally {
      _flushingStoredReadings = false;
    }
  }

  void _syncActiveDeliveryToDevice() {
    final deliveryId = _deliveryIdForStoredSync();
    unawaited(ble.setActiveDelivery(deliveryId ?? 0));
  }

  void _maybeFlushPendingStoredReadings() {
    if (_pendingStoredReadings.isNotEmpty) {
      unawaited(_flushPendingStoredReadings());
    }
  }

  Timer? _alarmHapticTimer;

  Future<void> _playAlarm(String level) async {
    if (DateTime.now().difference(_lastBeepTime).inSeconds < 5) return;
    _lastBeepTime = DateTime.now();

    if (level == 'warning') {
      // 3 sharp, loud beeps from our own asset so the sound is the same on
      // every device instead of whatever the phone's default alarm is.
      for (int i = 0; i < 3; i++) {
        FlutterRingtonePlayer().play(
          fromAsset: 'assets/sounds/alarm_beep_hi.wav',
          asAlarm: true,
          volume: 1.0,
        );
        HapticFeedback.heavyImpact();
        await Future.delayed(const Duration(milliseconds: 500));
        FlutterRingtonePlayer().stop();
        await Future.delayed(const Duration(milliseconds: 500));
      }
    } else if (level == 'critical') {
      // Critical loops until the alert clears or the screen is disposed so
      // it is loud and impossible to miss. AsAlarm is true so it punches
      // through silent / vibrate mode on Android; iOS uses the asset anyway.
      FlutterRingtonePlayer().play(
        fromAsset: 'assets/sounds/alarm_beep_hi.wav',
        looping: true,
        asAlarm: true,
        volume: 1.0,
      );
      HapticFeedback.heavyImpact();
      _alarmHapticTimer?.cancel();
      _alarmHapticTimer = Timer.periodic(
        const Duration(milliseconds: 500),
        (_) {
          if (!mounted) {
            _alarmHapticTimer?.cancel();
            return;
          }
          HapticFeedback.heavyImpact();
        },
      );
    }
  }

  void _stopAlarm() {
    _alarmHapticTimer?.cancel();
    _alarmHapticTimer = null;
    try {
      FlutterRingtonePlayer().stop();
    } catch (_) {}
  }

  void _showBluetoothScanner() {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (context) {
        return StatefulBuilder(
          builder: (context, setModalState) {
            return Container(
              height: MediaQuery.of(context).size.height * 0.6,
              decoration: const BoxDecoration(
                color: _T.surface,
                borderRadius: BorderRadius.vertical(top: Radius.circular(32)),
              ),
              padding: const EdgeInsets.all(16),
              child: Column(
                children: [
                  Container(
                    width: 40,
                    height: 4,
                    decoration: BoxDecoration(
                      color: _T.border,
                      borderRadius: BorderRadius.circular(2),
                    ),
                  ),
                  const SizedBox(height: 16),
                  const Text(
                    'Select ESP32 Sensor',
                    style: TextStyle(
                      fontSize: 18,
                      fontWeight: FontWeight.w800,
                      color: _T.text,
                    ),
                  ),
                  const SizedBox(height: 16),
                  Expanded(
                    child: StreamBuilder<List<ScanResult>>(
                      stream: ble.scanForDevices(),
                      builder: (context, snapshot) {
                        if (!snapshot.hasData) {
                          return const Center(child: Text('Starting scan...'));
                        }
                        final results = snapshot.data!;
                        if (results.isEmpty) {
                          return const Center(
                            child: Text('Scanning for nearby devices...'),
                          );
                        }
                        return ListView.builder(
                          itemCount: results.length,
                          itemBuilder: (context, i) {
                            final device = results[i].device;
                            final rawName =
                                results[i].advertisementData.advName;
                            final displayName = rawName.isNotEmpty
                                ? rawName
                                : 'Unknown Device (${device.remoteId})';

                            return ListTile(
                              leading: const Icon(
                                Icons.bluetooth,
                                color: _T.brand,
                              ),
                              title: Text(
                                displayName,
                                style: const TextStyle(
                                  fontWeight: FontWeight.w600,
                                ),
                              ),
                              subtitle: Text(device.remoteId.toString()),
                              onTap: () async {
                                ble.stopScan();
                                Navigator.pop(context);
                                await Future.delayed(
                                  const Duration(milliseconds: 500),
                                );
                                final messenger = ScaffoldMessenger.of(
                                  this.context,
                                );
                                messenger.showSnackBar(
                                  SnackBar(
                                    content: Text(
                                      'Connecting to $displayName...',
                                    ),
                                  ),
                                );
                                final success = await ble.connectToDevice(
                                  device,
                                );
                                if (!mounted) return;
                                if (success) {
                                  setState(() => bleStatus = 'Connected');
                                } else {
                                  messenger.showSnackBar(
                                    const SnackBar(
                                      content: Text('Failed to connect'),
                                      backgroundColor: Colors.red,
                                    ),
                                  );
                                }
                              },
                            );
                          },
                        );
                      },
                    ),
                  ),
                ],
              ),
            );
          },
        );
      },
    );
  }

  int? _parseInt(dynamic val) {
    if (val == null) return null;
    if (val is int) return val;
    if (val is String) return int.tryParse(val);
    return null;
  }

  int _parseIntOrZero(dynamic val) => _parseInt(val) ?? 0;

  Future<void> loadDeliveries() async {
    if (_isFetchingDeliveries) return;
    setState(() => _isFetchingDeliveries = true);

    try {
      final List<dynamic> data = await ApiService.getDeliveries(
        widget.driverId,
      );
      if (!mounted) return;

      final activeData = data.where((item) {
        if (item is Map) {
          return item['delivery_status'] != 'delivered' &&
              item['delivery_status'] != 'rejected';
        }
        return true;
      }).toList();

      Map<String, dynamic>? findActive(List<dynamic> list) {
        for (var item in list) {
          if (item is Map) {
            final status = (item['delivery_status'] ?? '').toString();
            if (status != 'delivered' && status != 'rejected') {
              return Map<String, dynamic>.from(item);
            }
          }
        }
        return null;
      }

      final active = findActive(activeData);

      if (active != null) {
        _gpsOrderId = _parseInt(active['order_id']);
      }

      if (_previousDeliveries.isEmpty) {
        _previousDeliveries = List.from(activeData);
        setState(() {
          deliveries = activeData;
          currentDeliveryId = active != null
              ? _parseInt(active['delivery_id'])
              : null;
        });
        _syncGpsWithDeliveries(activeData);
        _syncActiveDeliveryToDevice();
        _maybeFlushPendingStoredReadings();
        return;
      }

      final oldIds = _previousDeliveries
          .whereType<Map>()
          .map((d) => d['order_id']?.toString())
          .where((id) => id != null)
          .toSet();
      final newIds = activeData
          .whereType<Map>()
          .map((d) => d['order_id']?.toString())
          .where((id) => id != null)
          .toSet();
      final removed = oldIds.difference(newIds);
      final added = newIds.difference(oldIds);

      if (removed.isNotEmpty) {
        if (_justDeliveredOrderId != null &&
            removed.contains(_justDeliveredOrderId.toString())) {
          _showBanner(
            'Order #$_justDeliveredOrderId delivered successfully!',
            _T.success,
          );
          _justDeliveredOrderId = null;
        } else {
          _showBanner('Order #${removed.first} was reassigned', _T.warning);
        }
      } else if (added.isNotEmpty) {
        _showBanner('New order #${added.first} assigned', _T.success);
      }

      if (activeData.isEmpty && _previousDeliveries.isNotEmpty) {
        _showBanner(
          'No pending orders right now — new assignments will appear automatically.',
          _T.brand,
        );
      }

      _previousDeliveries = List.from(activeData);
      setState(() {
        deliveries = activeData;
        currentDeliveryId = active != null
            ? _parseInt(active['delivery_id'])
            : null;
      });
      _syncGpsWithDeliveries(activeData);
      _syncActiveDeliveryToDevice();
      _maybeFlushPendingStoredReadings();
    } catch (e) {
      debugPrint('Error loading deliveries: $e');
    } finally {
      if (mounted) setState(() => _isFetchingDeliveries = false);
    }
  }

  void _showBanner(String message, Color color) {
    setState(() {
      _bannerMessage = message;
      _bannerColor = color;
    });
    _bannerTimer?.cancel();
    _bannerTimer = Timer(const Duration(seconds: 5), () {
      if (mounted) setState(() => _bannerMessage = '');
    });
  }

  Future<void> updateStatus(
    dynamic rawDeliveryId,
    String status, {
    int? orderId,
  }) async {
    final deliveryId = _parseIntOrZero(rawDeliveryId);
    if (deliveryId == 0) return;
    if (_updatingDeliveryId == deliveryId) return;

    final messenger = ScaffoldMessenger.of(context);

    setState(() {
      _updatingDeliveryId = deliveryId;
      _optimisticStatus[deliveryId] = status;
    });

    final now = DateTime.now().toIso8601String();
    final result = await ApiService.updateDeliveryStatus(
      deliveryId,
      status,
      timestamp: now,
    );
    if (!mounted) return;

    if (result['success'] == true) {
      if (status == 'picked_up' || status == 'in_transit') {
        if (orderId != null) _startGpsUpdates(orderId);

        _directGpsTimer?.cancel();
        _directGpsTimer = Timer.periodic(const Duration(seconds: 10), (
          timer,
        ) async {
          if (_gpsOrderId == null) return;
          try {
            final pos = await Geolocator.getCurrentPosition(
              desiredAccuracy: LocationAccuracy.high,
            );
            await ApiService.saveDriverLocation(
              _gpsOrderId!,
              widget.driverId,
              pos.latitude,
              pos.longitude,
            );
          } catch (e) {
            debugPrint('📡 DIRECT GPS error: $e');
          }
        });
      } else if (status == 'delivered' || status == 'rejected') {
        _directGpsTimer?.cancel();
        _stopGpsUpdates();
        ForegroundService.stop();
        if (status == 'delivered' && orderId != null) {
          _justDeliveredOrderId = orderId;
        }
      }

      messenger.showSnackBar(
        SnackBar(
          content: Text('Updated to ${_label(status)}'),
          behavior: SnackBarBehavior.floating,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(12),
          ),
        ),
      );
      await loadDeliveries();
    } else {
      messenger.showSnackBar(
        SnackBar(
          content: Text(result['message']?.toString() ?? 'Update failed'),
          backgroundColor: _T.error,
          behavior: SnackBarBehavior.floating,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(12),
          ),
        ),
      );
    }

    if (mounted) {
      setState(() {
        _updatingDeliveryId = null;
        _optimisticStatus.remove(deliveryId);
      });
    }
  }

  Future<void> _markDelivered(int deliveryId, int? orderId) async {
    if (deliveryId == 0 || _updatingDeliveryId == deliveryId) return;

    final uploaded = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => ProofOfDeliverySheet(deliveryId: deliveryId),
    );

    if (uploaded != true || !mounted) return;

    _directGpsTimer?.cancel();
    _stopGpsUpdates();
    ForegroundService.stop();

    if (orderId != null) _justDeliveredOrderId = orderId;

    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: const Text('Proof of delivery saved — order completed'),
        backgroundColor: _T.success,
        behavior: SnackBarBehavior.floating,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      ),
    );
    await loadDeliveries();
  }

  Future<void> _rejectOrder(int deliveryId) async {
    if (deliveryId == 0) return;
    if (_updatingDeliveryId == deliveryId) return;

    final confirm = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(24)),
        title: const Text('Reject Order?'),
        content: const Text(
          'Are you sure you cannot deliver this order? It will be returned to the admin for reassignment.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const Text('Cancel'),
          ),
          TextButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Reject', style: TextStyle(color: _T.error)),
          ),
        ],
      ),
    );

    if (confirm != true) return;
    if (!mounted) return;

    final messenger = ScaffoldMessenger.of(context);

    setState(() {
      _updatingDeliveryId = deliveryId;
      _optimisticStatus[deliveryId] = 'rejected';
    });

    final res = await ApiService.updateDeliveryStatus(deliveryId, 'rejected');
    if (!mounted) return;

    final success = res['success'] == true;

    setState(() {
      _updatingDeliveryId = null;
      if (!success) _optimisticStatus.remove(deliveryId);
    });

    if (success) {
      _stopGpsUpdates();
      ForegroundService.stop();
      messenger.showSnackBar(
        SnackBar(
          content: const Text('Order rejected. Returning to admin.'),
          backgroundColor: _T.error,
          behavior: SnackBarBehavior.floating,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(12),
          ),
        ),
      );
      await loadDeliveries();
    } else {
      messenger.showSnackBar(
        SnackBar(content: Text(res['message'] ?? 'Failed to reject')),
      );
    }
  }

  Color statusColor(String status) {
    switch (status) {
      case 'assigned':
        return _T.warning;
      case 'picked_up':
        return const Color(0xFF1565C0);
      case 'in_transit':
        return _T.brand;
      case 'delivered':
        return _T.success;
      case 'rejected':
        return _T.error;
      default:
        return _T.muted;
    }
  }

  String _label(String s) => s.replaceAll('_', ' ').toUpperCase();

  String _effectiveStatus(Map<String, dynamic> card) {
    final id = _parseInt(card['delivery_id']);
    if (id != null && _optimisticStatus.containsKey(id)) {
      return _optimisticStatus[id]!;
    }
    return (card['delivery_status'] ?? 'assigned').toString();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: _T.bg,
      body: SafeArea(
        bottom: false,
        child: RefreshIndicator(
          color: _T.brand,
          onRefresh: loadDeliveries,
          child: SingleChildScrollView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.only(bottom: 100),
            child: Column(
              children: [
                // -- Branded header -------------------------------------------
                Padding(
                  padding: const EdgeInsets.fromLTRB(20, 16, 20, 12),
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Row(
                        children: [
                          Container(
                            height: 40,
                            width: 40,
                            decoration: const BoxDecoration(
                              color: _T.brand,
                              shape: BoxShape.circle,
                            ),
                            alignment: Alignment.center,
                            child: const Icon(
                              Icons.local_shipping_rounded,
                              color: Colors.white,
                              size: 20,
                            ),
                          ),
                          const SizedBox(width: 12),
                          Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              const Text(
                                'KIMFRESH',
                                style: TextStyle(
                                  fontSize: 16,
                                  fontWeight: FontWeight.w900,
                                  color: _T.text,
                                  letterSpacing: 0.5,
                                ),
                              ),
                              Text(
                                'Driver • ${widget.driverName}',
                                style: TextStyle(
                                  fontSize: 12,
                                  fontWeight: FontWeight.w500,
                                  color: _T.muted.withOpacity(0.8),
                                ),
                              ),
                            ],
                          ),
                        ],
                      ),
                    ],
                  ),
                ),

                // -- Banner ---------------------------------------------------
                if (_bannerMessage.isNotEmpty)
                  Container(
                    margin: const EdgeInsets.fromLTRB(20, 0, 20, 12),
                    padding: const EdgeInsets.symmetric(
                      horizontal: 14,
                      vertical: 12,
                    ),
                    decoration: BoxDecoration(
                      color: _bannerColor,
                      borderRadius: BorderRadius.circular(14),
                    ),
                    child: Row(
                      children: [
                        Icon(
                          _bannerColor == _T.warning
                              ? Icons.warning_amber_rounded
                              : Icons.check_circle_outline_rounded,
                          color: Colors.white,
                          size: 20,
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: Text(
                            _bannerMessage,
                            style: const TextStyle(
                              color: Colors.white,
                              fontWeight: FontWeight.w600,
                              fontSize: 13,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),

                // -- GPS indicator --------------------------------------------
                if (_gpsOrderId != null)
                  Container(
                    margin: const EdgeInsets.fromLTRB(20, 0, 20, 12),
                    padding: const EdgeInsets.symmetric(
                      horizontal: 12,
                      vertical: 8,
                    ),
                    decoration: BoxDecoration(
                      color: _T.brand.withOpacity(0.08),
                      borderRadius: BorderRadius.circular(10),
                      border: Border.all(color: _T.brand.withOpacity(0.25)),
                    ),
                    child: Row(
                      children: [
                        const Icon(
                          Icons.gps_fixed_rounded,
                          size: 16,
                          color: _T.brand,
                        ),
                        const SizedBox(width: 8),
                        Text(
                          'Sharing live GPS for order #$_gpsOrderId',
                          style: const TextStyle(
                            fontSize: 12,
                            fontWeight: FontWeight.w600,
                            color: _T.brand,
                          ),
                        ),
                      ],
                    ),
                  ),

                // ── LIVE TEMPERATURE & HUMIDITY GRAPH ──
                Padding(
                  padding: const EdgeInsets.only(top: 12),
                  child: _buildLiveSensorsGraph(),
                ),

                // -- Deliveries list ------------------------------------------
                if (deliveries.isEmpty)
                  Container(
                    constraints: BoxConstraints(
                      minHeight: MediaQuery.of(context).size.height * 0.3,
                    ),
                    child: _buildEmpty(),
                  )
                else
                  ListView.builder(
                    padding: const EdgeInsets.fromLTRB(20, 16, 20, 24),
                    shrinkWrap: true,
                    physics: const NeverScrollableScrollPhysics(),
                    itemCount: deliveries.length,
                    itemBuilder: (context, i) =>
                        _buildDeliveryCard(deliveries[i]),
                  ),
              ],
            ),
          ),
        ),
      ),

      // -- Dock nav ---------------------------------------------------------
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(30),
              boxShadow: [
                BoxShadow(
                  color: Colors.black.withOpacity(0.08),
                  blurRadius: 24,
                  offset: const Offset(0, 8),
                ),
              ],
            ),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                _buildDockIcon(
                  icon: Icons.local_shipping_outlined,
                  label: 'History',
                  onTap: () => Navigator.push(
                    context,
                    MaterialPageRoute(
                      builder: (_) =>
                          DeliveryHistoryScreen(driverId: widget.driverId),
                    ),
                  ),
                ),
                _buildDockIcon(
                  icon: Icons.sensors_rounded,
                  label: 'Sensors',
                  onTap: () => Navigator.push(
                    context,
                    MaterialPageRoute(
                      builder: (_) => SensorHistoryScreen(
                        driverId: widget.driverId,
                        deliveryId: currentDeliveryId,
                      ),
                    ),
                  ),
                ),
                _buildDockIcon(
                  icon: Icons.person_rounded,
                  label: 'Profile',
                  onTap: () => Navigator.push(
                    context,
                    MaterialPageRoute(
                      builder: (_) => ProfileScreen(
                        driverId: widget.driverId,
                        driverName: widget.driverName,
                        role: 'driver',
                      ),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  // ── LIVE SENSORS GRAPH BUILDER (TEMP & HUM) ──
  Widget _buildLiveSensorsGraph() {
    final bool hasData = _tempHistory.isNotEmpty;
    final bool isCritical = currentAlertLevel == 'critical';
    final bool isWarning = currentAlertLevel == 'warning';
    final bool hasAlert = isCritical || isWarning;
    final Color alertColor = isCritical ? _T.error : _T.warning;
    final List<double> displayTemp = hasData ? _tempHistory : [0.0, 0.0];
    final List<double> displayHum = _humHistory.isNotEmpty
        ? _humHistory
        : [0.0, 0.0];

    return Container(
      margin: const EdgeInsets.fromLTRB(20, 0, 20, 0),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: _T.surface,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(
          color: hasAlert ? alertColor : _T.border,
          width: hasAlert ? 1.5 : 1,
        ),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // Header Row
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Row(
                children: [
                  Icon(
                    Icons.show_chart_rounded,
                    size: 18,
                    color: hasAlert
                        ? alertColor
                        : (hasData ? _T.brand : _T.muted),
                  ),
                  const SizedBox(width: 8),
                  const Text(
                    'Live Sensors',
                    style: TextStyle(
                      fontSize: 13,
                      fontWeight: FontWeight.w700,
                      color: _T.text,
                    ),
                  ),
                ],
              ),
              Text(
                isCritical
                    ? 'CRITICAL'
                    : isWarning
                    ? 'WARNING'
                    : hasData
                    ? 'Connected'
                    : 'Waiting...',
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                  color: isCritical
                      ? _T.error
                      : isWarning
                      ? _T.warning
                      : hasData
                      ? _T.success
                      : _T.muted,
                ),
              ),
            ],
          ),
          const SizedBox(height: 16),

          // ── Temperature Chart ──
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              const Text(
                'Temperature',
                style: TextStyle(fontSize: 12, color: _T.muted),
              ),
              Text(
                hasData && currentTemp != null
                    ? '${currentTemp!.toStringAsFixed(1)} °C'
                    : '-- °C',
                style: TextStyle(
                  fontSize: 14,
                  fontWeight: FontWeight.w900,
                  color: hasAlert
                      ? alertColor
                      : (hasData ? _T.brand : _T.muted),
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          SizedBox(
            height: 70,
            child: Stack(
              children: [
                LineChart(
                  LineChartData(
                    minY: 0,
                    maxY: 20,
                    gridData: FlGridData(
                      show: true,
                      drawVerticalLine: false,
                      horizontalInterval: 5,
                      getDrawingHorizontalLine: (value) => FlLine(
                        color: _T.border.withOpacity(0.5),
                        strokeWidth: 1,
                        dashArray: [4, 4],
                      ),
                    ),
                    titlesData: const FlTitlesData(show: false),
                    borderData: FlBorderData(show: false),
                    lineTouchData: const LineTouchData(enabled: false),
                    lineBarsData: [
                      LineChartBarData(
                        spots: List.generate(
                          displayTemp.length,
                          (i) => FlSpot(i.toDouble(), displayTemp[i]),
                        ),
                        isCurved: true,
                        color: hasData
                            ? (hasAlert ? alertColor : _T.brand)
                            : _T.border.withOpacity(0.8),
                        barWidth: 3,
                        isStrokeCapRound: true,
                        dotData: const FlDotData(show: false),
                        belowBarData: BarAreaData(
                          show: true,
                          gradient: LinearGradient(
                            colors: [
                              (hasData
                                      ? (hasAlert ? alertColor : _T.brand)
                                      : _T.border)
                                  .withOpacity(0.3),
                              (hasData
                                      ? (hasAlert ? alertColor : _T.brand)
                                      : _T.border)
                                  .withOpacity(0.0),
                            ],
                            begin: Alignment.topCenter,
                            end: Alignment.bottomCenter,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
                if (!hasData)
                  Positioned.fill(
                    child: Center(
                      child: Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 12,
                          vertical: 6,
                        ),
                        decoration: BoxDecoration(
                          color: Colors.white.withOpacity(0.85),
                          borderRadius: BorderRadius.circular(20),
                        ),
                        child: Text(
                          'Waiting for sensor...',
                          style: TextStyle(
                            fontSize: 11,
                            fontWeight: FontWeight.w600,
                            color: _T.muted,
                          ),
                        ),
                      ),
                    ),
                  ),
              ],
            ),
          ),

          const SizedBox(height: 16),
          const Divider(height: 1, color: _T.border),
          const SizedBox(height: 16),

          // ── Humidity Chart ──
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              const Text(
                'Humidity',
                style: TextStyle(fontSize: 12, color: _T.muted),
              ),
              Text(
                hasData && currentHum != null
                    ? '${currentHum!.toStringAsFixed(1)} %'
                    : '-- %',
                style: TextStyle(
                  fontSize: 14,
                  fontWeight: FontWeight.w900,
                  color: hasData
                      ? const Color(0xFF00A86B)
                      : _T.muted, // Jade Green
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          SizedBox(
            height: 70,
            child: Stack(
              children: [
                LineChart(
                  LineChartData(
                    minY: 0,
                    maxY: 100,
                    gridData: FlGridData(
                      show: true,
                      drawVerticalLine: false,
                      horizontalInterval: 25,
                      getDrawingHorizontalLine: (value) => FlLine(
                        color: _T.border.withOpacity(0.5),
                        strokeWidth: 1,
                        dashArray: [4, 4],
                      ),
                    ),
                    titlesData: const FlTitlesData(show: false),
                    borderData: FlBorderData(show: false),
                    lineTouchData: const LineTouchData(enabled: false),
                    lineBarsData: [
                      LineChartBarData(
                        spots: List.generate(
                          displayHum.length,
                          (i) => FlSpot(i.toDouble(), displayHum[i]),
                        ),
                        isCurved: true,
                        color: hasData
                            ? const Color(0xFF00A86B)
                            : _T.border.withOpacity(0.8),
                        barWidth: 3,
                        isStrokeCapRound: true,
                        dotData: const FlDotData(show: false),
                        belowBarData: BarAreaData(
                          show: true,
                          gradient: LinearGradient(
                            colors: [
                              (hasData ? const Color(0xFF00A86B) : _T.border)
                                  .withOpacity(0.3),
                              (hasData ? const Color(0xFF00A86B) : _T.border)
                                  .withOpacity(0.0),
                            ],
                            begin: Alignment.topCenter,
                            end: Alignment.bottomCenter,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
                if (!hasData)
                  Positioned.fill(
                    child: Center(
                      child: Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 12,
                          vertical: 6,
                        ),
                        decoration: BoxDecoration(
                          color: Colors.white.withOpacity(0.85),
                          borderRadius: BorderRadius.circular(20),
                        ),
                        child: Text(
                          'Waiting for sensor...',
                          style: TextStyle(
                            fontSize: 11,
                            fontWeight: FontWeight.w600,
                            color: _T.muted,
                          ),
                        ),
                      ),
                    ),
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildDockIcon({
    required IconData icon,
    required String label,
    required VoidCallback onTap,
    int badgeCount = 0,
  }) {
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: onTap,
      child: SizedBox(
        width: 80,
        height: 56,
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          mainAxisSize: MainAxisSize.max,
          children: [
            Stack(
              clipBehavior: Clip.none,
              children: [
                const Icon(Icons.circle, color: Colors.transparent, size: 0),
                Icon(icon, color: const Color(0xFFB0B3B8), size: 24),
                if (badgeCount > 0)
                  Positioned(
                    right: -6,
                    top: -4,
                    child: Container(
                      padding: const EdgeInsets.all(4),
                      decoration: const BoxDecoration(
                        color: _T.brand,
                        shape: BoxShape.circle,
                      ),
                      child: Text(
                        '$badgeCount',
                        style: const TextStyle(
                          color: Colors.white,
                          fontSize: 10,
                          fontWeight: FontWeight.bold,
                        ),
                      ),
                    ),
                  ),
              ],
            ),
            const SizedBox(height: 4),
            Text(
              label,
              style: const TextStyle(
                color: Color(0xFFB0B3B8),
                fontSize: 11,
                fontWeight: FontWeight.w500,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildDeliveryCard(dynamic d) {
    if (d is! Map) return const SizedBox.shrink();
    final cardMap = Map<String, dynamic>.from(d);
    final items = cardMap['items'] as List? ?? [];
    final status = _effectiveStatus(cardMap);
    final color = statusColor(status);
    final orderId = cardMap['order_id']?.toString() ?? '-';
    final orderIdInt = _parseInt(cardMap['order_id']);
    final deliveryId = cardMap['delivery_id'];
    final isUpdating = _updatingDeliveryId == _parseInt(deliveryId);

    String? nextStatus;
    String? nextLabel;
    if (status == 'assigned') {
      // Accepting the assigned order is what puts the driver on delivery.
      nextStatus = 'picked_up';
      nextLabel = 'Accept order';
    } else if (status == 'picked_up') {
      nextStatus = 'in_transit';
      nextLabel = 'Start transit';
    } else if (status == 'in_transit') {
      nextStatus = 'delivered';
      nextLabel = 'Confirm delivered';
    }

    return Container(
      margin: const EdgeInsets.only(bottom: 16),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: _T.border),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withOpacity(0.03),
            blurRadius: 8,
            offset: const Offset(0, 2),
          ),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // Header row
          Row(
            children: [
              Container(
                height: 36,
                width: 36,
                decoration: BoxDecoration(
                  color: color.withOpacity(0.1),
                  borderRadius: BorderRadius.circular(10),
                ),
                alignment: Alignment.center,
                child: Icon(Icons.receipt_long_rounded, size: 18, color: color),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  'Order #$orderId',
                  style: const TextStyle(
                    fontSize: 15,
                    fontWeight: FontWeight.w800,
                    color: _T.text,
                    letterSpacing: -0.3,
                  ),
                ),
              ),
              Material(
                color: Colors.transparent,
                child: InkWell(
                  borderRadius: BorderRadius.circular(20),
                  onTap: () {
                    Navigator.push(
                      context,
                      MaterialPageRoute(
                        builder: (_) => DriverMapScreen(
                          orderId: orderIdInt ?? 0,
                          orderStatus: status,
                          retailerName: cardMap['retailer_name']?.toString(),
                          retailerAddress: cardMap['retailer_address']
                              ?.toString(),
                        ),
                      ),
                    );
                  },
                  child: Container(
                    margin: const EdgeInsets.only(right: 8),
                    padding: const EdgeInsets.symmetric(
                      horizontal: 10,
                      vertical: 5,
                    ),
                    decoration: BoxDecoration(
                      color: _T.brand.withOpacity(0.08),
                      borderRadius: BorderRadius.circular(20),
                    ),
                    child: const Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Icon(Icons.map_outlined, size: 13, color: _T.brand),
                        SizedBox(width: 4),
                        Text(
                          'Map',
                          style: TextStyle(
                            fontSize: 11,
                            fontWeight: FontWeight.w700,
                            color: _T.brand,
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
              // Status pill
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                decoration: BoxDecoration(
                  color: color.withOpacity(0.1),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Text(
                  _label(status),
                  style: TextStyle(
                    color: color,
                    fontSize: 10,
                    fontWeight: FontWeight.w800,
                    letterSpacing: 0.5,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),

          _infoRow(
            Icons.storefront_rounded,
            (cardMap['retailer_name'] ?? '-').toString(),
          ),
          const SizedBox(height: 8),
          _infoRow(
            Icons.location_on_outlined,
            (cardMap['retailer_address'] ?? '-').toString(),
          ),
          const SizedBox(height: 8),
          _infoRow(
            Icons.phone_outlined,
            (cardMap['retailer_phone'] ?? '-').toString(),
          ),

          if (items.isNotEmpty) ...[
            const SizedBox(height: 12),
            Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: _T.bg,
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: _T.border),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text(
                    'ORDER ITEMS',
                    style: TextStyle(
                      fontSize: 10,
                      fontWeight: FontWeight.w800,
                      color: _T.muted,
                      letterSpacing: 0.6,
                    ),
                  ),
                  const SizedBox(height: 8),
                  ...items.map((it) {
                    if (it is! Map) return const SizedBox.shrink();
                    final productName =
                        it['product_name']?.toString() ??
                        it['name']?.toString() ??
                        'Unknown Product';
                    final qty = it['quantity']?.toString() ?? '1';
                    return Padding(
                      padding: const EdgeInsets.symmetric(vertical: 4),
                      child: Row(
                        children: [
                          Container(
                            width: 6,
                            height: 6,
                            decoration: const BoxDecoration(
                              color: _T.brand,
                              shape: BoxShape.circle,
                            ),
                          ),
                          const SizedBox(width: 8),
                          Expanded(
                            child: Text(
                              productName,
                              style: const TextStyle(
                                fontSize: 13,
                                fontWeight: FontWeight.w500,
                                color: _T.text,
                              ),
                            ),
                          ),
                          Text(
                            'x$qty',
                            style: const TextStyle(
                              fontSize: 13,
                              fontWeight: FontWeight.bold,
                              color: _T.muted,
                            ),
                          ),
                        ],
                      ),
                    );
                  }),
                ],
              ),
            ),
          ],

          if (nextStatus != null) ...[
            const SizedBox(height: 14),
            Row(
              children: [
                if (status == 'assigned') ...[
                  Expanded(
                    child: OutlinedButton(
                      onPressed: isUpdating
                          ? null
                          : () => _rejectOrder(_parseIntOrZero(deliveryId)),
                      style: OutlinedButton.styleFrom(
                        foregroundColor: _T.error,
                        side: const BorderSide(color: _T.error),
                        padding: const EdgeInsets.symmetric(vertical: 14),
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(12),
                        ),
                      ),
                      child: const Text(
                        'Reject',
                        style: TextStyle(fontWeight: FontWeight.bold),
                      ),
                    ),
                  ),
                  const SizedBox(width: 10),
                ],
                Expanded(
                  flex: 2,
                  child: ElevatedButton(
                    onPressed: isUpdating
                        ? null
                        : () {
                            if (nextStatus == 'delivered') {
                              _markDelivered(
                                _parseIntOrZero(deliveryId),
                                orderIdInt,
                              );
                            } else {
                              updateStatus(
                                deliveryId,
                                nextStatus!,
                                orderId: orderIdInt,
                              );
                            }
                          },
                    style: ElevatedButton.styleFrom(
                      backgroundColor: isUpdating ? _T.muted : _T.brand,
                      elevation: 0,
                      padding: const EdgeInsets.symmetric(vertical: 14),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(12),
                      ),
                    ),
                    child: isUpdating
                        ? const SizedBox(
                            width: 18,
                            height: 18,
                            child: CircularProgressIndicator(
                              strokeWidth: 2.5,
                              valueColor: AlwaysStoppedAnimation<Color>(
                                Colors.white,
                              ),
                            ),
                          )
                        : Text(
                            nextLabel!,
                            style: const TextStyle(
                              fontWeight: FontWeight.bold,
                              color: Colors.white,
                            ),
                          ),
                  ),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }

  Widget _infoRow(IconData icon, String text) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Icon(icon, size: 15, color: _T.muted),
        const SizedBox(width: 8),
        Expanded(
          child: Text(
            text,
            style: const TextStyle(fontSize: 13, color: _T.text, height: 1.4),
          ),
        ),
      ],
    );
  }

  Widget _buildEmpty() {
    return Center(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 72,
            height: 72,
            decoration: BoxDecoration(
              color: _T.brand.withOpacity(0.06),
              shape: BoxShape.circle,
            ),
            alignment: Alignment.center,
            child: Icon(
              Icons.inbox_rounded,
              size: 32,
              color: _T.brand.withOpacity(0.7),
            ),
          ),
          const SizedBox(height: 16),
          const Text(
            'No pending orders right now',
            style: TextStyle(
              fontSize: 15,
              fontWeight: FontWeight.w700,
              color: _T.text,
            ),
          ),
          const SizedBox(height: 4),
          const Text(
            'New assignments will appear here automatically. Pull down to refresh.',
            textAlign: TextAlign.center,
            style: TextStyle(fontSize: 12, color: _T.muted),
          ),
        ],
      ),
    );
  }
}

// ---------------------------------------------------------------------------
// Proof-of-delivery sheet
// ---------------------------------------------------------------------------
class ProofOfDeliverySheet extends StatefulWidget {
  final int deliveryId;

  const ProofOfDeliverySheet({super.key, required this.deliveryId});

  @override
  State<ProofOfDeliverySheet> createState() => _ProofOfDeliverySheetState();
}

class _ProofOfDeliverySheetState extends State<ProofOfDeliverySheet> {
  final ImagePicker _picker = ImagePicker();
  XFile? _photo;
  bool _uploading = false;
  String? _error;

  Future<void> _pick(ImageSource source) async {
    try {
      final picked = await _picker.pickImage(
        source: source,
        imageQuality: 70,
        maxWidth: 1600,
      );
      if (picked == null) return;
      if (!mounted) return;
      setState(() {
        _photo = picked;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(
        () => _error =
            'Could not open ${source == ImageSource.camera ? 'camera' : 'gallery'}: $e',
      );
    }
  }

  Future<void> _submit() async {
    if (_photo == null || _uploading) return;
    setState(() {
      _uploading = true;
      _error = null;
    });

    final res = await ApiService.uploadDeliveryProof(
      widget.deliveryId,
      _photo!.path,
    );

    if (!mounted) return;

    if (res['success'] == true) {
      Navigator.pop(context, true);
      return;
    }

    setState(() {
      _uploading = false;
      _error = res['message']?.toString() ?? 'Upload failed. Please try again.';
    });
  }

  @override
  Widget build(BuildContext context) {
    final hasPhoto = _photo != null;

    return Container(
      decoration: const BoxDecoration(
        color: _T.surface,
        borderRadius: BorderRadius.vertical(top: Radius.circular(32)),
      ),
      padding: EdgeInsets.only(
        bottom: MediaQuery.of(context).viewInsets.bottom,
      ),
      child: SafeArea(
        top: false,
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(20, 12, 20, 24),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Center(
                child: Container(
                  height: 5,
                  width: 48,
                  decoration: BoxDecoration(
                    color: _T.border,
                    borderRadius: BorderRadius.circular(4),
                  ),
                ),
              ),
              const SizedBox(height: 20),
              Row(
                children: [
                  Container(
                    height: 44,
                    width: 44,
                    decoration: BoxDecoration(
                      color: _T.brand.withOpacity(0.08),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    alignment: Alignment.center,
                    child: const Icon(
                      Icons.verified_rounded,
                      color: _T.brand,
                      size: 22,
                    ),
                  ),
                  const SizedBox(width: 12),
                  const Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'Proof of Delivery',
                          style: TextStyle(
                            fontSize: 20,
                            fontWeight: FontWeight.w800,
                            color: _T.text,
                            letterSpacing: -0.5,
                          ),
                        ),
                        Text(
                          'Attach a photo to complete this order',
                          style: TextStyle(
                            fontSize: 12,
                            color: _T.muted,
                            fontWeight: FontWeight.w500,
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 16),
              Container(
                height: 220,
                decoration: BoxDecoration(
                  color: _T.bg,
                  borderRadius: BorderRadius.circular(14),
                  border: Border.all(color: _T.border),
                ),
                clipBehavior: Clip.antiAlias,
                child: hasPhoto
                    ? Image.file(File(_photo!.path), fit: BoxFit.cover)
                    : Column(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: const [
                          Icon(
                            Icons.add_a_photo_outlined,
                            size: 44,
                            color: _T.muted,
                          ),
                          SizedBox(height: 10),
                          Text(
                            'No photo yet',
                            style: TextStyle(fontSize: 13, color: _T.muted),
                          ),
                        ],
                      ),
              ),
              const SizedBox(height: 12),
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: _uploading
                          ? null
                          : () => _pick(ImageSource.camera),
                      icon: const Icon(Icons.photo_camera_outlined, size: 18),
                      label: Text(hasPhoto ? 'Retake' : 'Take photo'),
                      style: OutlinedButton.styleFrom(
                        foregroundColor: _T.brand,
                        side: const BorderSide(color: _T.brand),
                        padding: const EdgeInsets.symmetric(vertical: 13),
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(12),
                        ),
                      ),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: _uploading
                          ? null
                          : () => _pick(ImageSource.gallery),
                      icon: const Icon(Icons.photo_library_outlined, size: 18),
                      label: const Text('Gallery'),
                      style: OutlinedButton.styleFrom(
                        foregroundColor: _T.text,
                        side: const BorderSide(color: _T.border),
                        padding: const EdgeInsets.symmetric(vertical: 13),
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(12),
                        ),
                      ),
                    ),
                  ),
                ],
              ),
              if (_error != null) ...[
                const SizedBox(height: 12),
                Text(
                  _error!,
                  style: const TextStyle(fontSize: 13, color: _T.error),
                ),
              ],
              const SizedBox(height: 16),
              SizedBox(
                height: 52,
                child: ElevatedButton(
                  onPressed: (!hasPhoto || _uploading) ? null : _submit,
                  style: ElevatedButton.styleFrom(
                    backgroundColor: _T.brand,
                    disabledBackgroundColor: _T.border,
                    disabledForegroundColor: _T.muted,
                    elevation: 0,
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(16),
                    ),
                  ),
                  child: _uploading
                      ? const SizedBox(
                          width: 20,
                          height: 20,
                          child: CircularProgressIndicator(
                            strokeWidth: 2.5,
                            valueColor: AlwaysStoppedAnimation<Color>(
                              Colors.white,
                            ),
                          ),
                        )
                      : const Text(
                          'Submit & complete delivery',
                          style: TextStyle(
                            fontWeight: FontWeight.bold,
                            fontSize: 15,
                          ),
                        ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
