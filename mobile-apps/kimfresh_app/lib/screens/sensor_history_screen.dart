import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_ringtone_player/flutter_ringtone_player.dart';
import 'package:flutter_blue_plus/flutter_blue_plus.dart';
import '../services/api.dart';
import '../services/ble_service.dart';
import '../theme/app_theme.dart';

class _T {
  static const brand = AppColors.burgundy;
  static const bg = AppColors.canvas;
  static const surface = AppColors.surface;
  static const border = AppColors.border;
  static const text = AppColors.textPrimary;
  static const muted = AppColors.textSecondary;
  static const success = AppColors.success;
  static const error = AppColors.danger;
  static const warning = AppColors.warning;
}

class SensorHistoryScreen extends StatefulWidget {
  final int driverId;
  final int? deliveryId;

  SensorHistoryScreen({required this.driverId, this.deliveryId});

  @override
  _SensorHistoryScreenState createState() => _SensorHistoryScreenState();
}

class _SensorHistoryScreenState extends State<SensorHistoryScreen> {
  // ---- raw + grouped data ------------------------------------------------
  List<dynamic> readings = [];
  Map<int, List<dynamic>> _readingsByDelivery = {};
  Map<int, Map<String, dynamic>> _deliveryById = {};
  Set<int> _alertDeliveryIds = {};
  int? _expandedDeliveryId;
  bool _didInitialExpand = false;

  bool loading = true;
  Timer? _timer;
  DateTime _lastSaved = DateTime.now();

  // ---- search ------------------------------------------------------------
  final TextEditingController _searchController = TextEditingController();
  String _searchQuery = '';
  String _rangeFilter = 'all'; // 'all' | 'today' | 'week'

  // ---- pagination --------------------------------------------------------
  int _currentPage = 1;
  static const int _pageSize = 5;

  final BleService ble = BleService.instance;

  String bleStatus = 'Not connected';
  double? currentTemp;
  double? currentHum;

  String currentAlertLevel = 'safe';
  String _lastAlertLevel = 'safe';
  DateTime _lastBeepTime = DateTime(0);

  StreamSubscription? _bleSub;

  @override
  void initState() {
    super.initState();
    loadHistory();
    initBle();
    _timer = Timer.periodic(const Duration(seconds: 10), (_) {
      if (mounted) loadHistory(silent: true);
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    _bleSub?.cancel();
    _searchController.dispose();
    _stopAlarm();
    super.dispose();
  }

  // -------------------------------------------------------------------------
  // DATA LOADING + GROUPING
  // -------------------------------------------------------------------------
  Future<void> loadHistory({bool silent = false}) async {
    if (!silent) setState(() => loading = true);

    final results = await Future.wait([
      ApiService.getDeliveries(widget.driverId),
      ApiService.getSensorHistory(widget.driverId),
    ]);

    if (!mounted) return;

    final deliveries = results[0];
    final sensorRows = results[1];

    final deliveryById = <int, Map<String, dynamic>>{};
    for (final d in deliveries) {
      if (d is! Map) continue;
      final id = _asInt(d['delivery_id']);
      if (id == null) continue;
      deliveryById[id] = Map<String, dynamic>.from(d);
    }

    final now = DateTime.now();
    final filteredRows = sensorRows.where((r) {
      if (_rangeFilter == 'all') return true;
      final ts = DateTime.tryParse(r['reading_timestamp']?.toString() ?? '');
      if (ts == null) return false;
      final local = ts.toLocal();
      if (_rangeFilter == 'today') {
        return local.year == now.year &&
            local.month == now.month &&
            local.day == now.day;
      }
      final monday = DateTime(now.year, now.month, now.day)
          .subtract(Duration(days: now.weekday - 1));
      return !local.isBefore(monday);
    }).toList();

    final grouped = <int, List<dynamic>>{};
    final alerts = <int>{};
    for (final r in filteredRows) {
      final dId = _asInt(r['delivery_id']) ?? 0;
      grouped.putIfAbsent(dId, () => []).add(r);

      final isAlert =
          r['is_alert'] == true || r['is_alert'] == 1 || r['is_alert'] == '1';
      if (isAlert) alerts.add(dId);
    }

    for (final list in grouped.values) {
      list.sort((a, b) {
        final ta = DateTime.tryParse(a['reading_timestamp']?.toString() ?? '');
        final tb = DateTime.tryParse(b['reading_timestamp']?.toString() ?? '');
        if (ta == null || tb == null) return 0;
        return tb.compareTo(ta);
      });
    }

    setState(() {
      readings = filteredRows;
      _deliveryById = deliveryById;
      _readingsByDelivery = grouped;
      _alertDeliveryIds = alerts;
      loading = false;

      // Only auto-expand on the very first load. After that, respect the
      // user's manual expand/collapse state.
      if (!_didInitialExpand) {
        _didInitialExpand = true;
        _expandedDeliveryId = _pickDefaultExpanded();
      } else if (_expandedDeliveryId != null &&
          !grouped.containsKey(_expandedDeliveryId)) {
        _expandedDeliveryId = null;
      }

      // Clamp page if data changed.
      if (_currentPage > _totalPages) _currentPage = _totalPages;
    });
  }

  int? _asInt(dynamic v) {
    if (v == null) return null;
    if (v is int) return v;
    return int.tryParse(v.toString());
  }

  int? _pickDefaultExpanded() {
    for (final entry in _deliveryById.entries) {
      final status = (entry.value['delivery_status'] ?? '').toString();
      if ((status == 'picked_up' || status == 'in_transit') &&
          _readingsByDelivery.containsKey(entry.key)) {
        return entry.key;
      }
    }
    if (_readingsByDelivery.isEmpty) return null;
    final ids = _readingsByDelivery.keys.toList()
      ..sort((a, b) {
        final ta = _newestTimestamp(_readingsByDelivery[a]!);
        final tb = _newestTimestamp(_readingsByDelivery[b]!);
        return (tb ?? DateTime(0)).compareTo(ta ?? DateTime(0));
      });
    return ids.first;
  }

  DateTime? _newestTimestamp(List<dynamic> list) {
    DateTime? newest;
    for (final r in list) {
      final t = DateTime.tryParse(r['reading_timestamp']?.toString() ?? '');
      if (t != null && (newest == null || t.isAfter(newest))) newest = t;
    }
    return newest;
  }

  /// Delivery IDs after search filter, sorted newest-first.
  List<int> _sortedDeliveryIds() {
    final q = _searchQuery.trim().toLowerCase();

    final ids = _readingsByDelivery.keys.where((dId) {
      if (q.isEmpty) return true;
      if (dId == 0) return 'unassigned'.contains(q);
      final meta = _deliveryById[dId];
      if (meta == null) return dId.toString().contains(q);
      final orderId = (meta['order_id']?.toString() ?? '').toLowerCase();
      final retailer = (meta['retailer_name']?.toString() ?? '').toLowerCase();
      return orderId.contains(q) || retailer.contains(q);
    }).toList();

    ids.sort((a, b) {
      final da = _deliveryById[a];
      final db = _deliveryById[b];
      if (a == 0) return 1;
      if (b == 0) return -1;
      final ta = da?['order_date'] != null
          ? DateTime.tryParse(da!['order_date'].toString())
          : _newestTimestamp(_readingsByDelivery[a]!);
      final tb = db?['order_date'] != null
          ? DateTime.tryParse(db!['order_date'].toString())
          : _newestTimestamp(_readingsByDelivery[b]!);
      return (tb ?? DateTime(0)).compareTo(ta ?? DateTime(0));
    });
    return ids;
  }

  // ---- pagination helpers ------------------------------------------------
  int get _totalFiltered => _sortedDeliveryIds().length;

  int get _totalPages {
    final total = _totalFiltered;
    return total == 0 ? 1 : ((total - 1) ~/ _pageSize) + 1;
  }

  List<int> get _pagedDeliveryIds {
    final all = _sortedDeliveryIds();
    final start = (_currentPage - 1) * _pageSize;
    final end = (start + _pageSize).clamp(0, all.length);
    if (start >= all.length) return const [];
    return all.sublist(start, end);
  }

  ({double? minT, double? maxT, double? minH, double? maxH, int alerts})
  _summaryFor(List<dynamic> list) {
    double? minT, maxT, minH, maxH;
    int alerts = 0;
    for (final r in list) {
      final t = double.tryParse(r['temperature']?.toString() ?? '');
      final h = double.tryParse(r['humidity']?.toString() ?? '');
      if (t != null) {
        minT = minT == null ? t : (t < minT ? t : minT);
        maxT = maxT == null ? t : (t > maxT ? t : maxT);
      }
      if (h != null) {
        minH = minH == null ? h : (h < minH ? h : minH);
        maxH = maxH == null ? h : (h > maxH ? h : maxH);
      }
      if (r['is_alert'] == true || r['is_alert'] == 1 || r['is_alert'] == '1') {
        alerts++;
      }
    }
    return (minT: minT, maxT: maxT, minH: minH, maxH: maxH, alerts: alerts);
  }

  // -------------------------------------------------------------------------
  // BLE
  // -------------------------------------------------------------------------
  void initBle() {
    try {
      if (!ble.isConnected) {
        setState(() => bleStatus = 'Connecting...');
        ble.connectToSavedDevice().then((success) {
          if (success && mounted) {
            setState(() => bleStatus = 'Connected');
          } else if (mounted) {
            setState(() => bleStatus = 'Not connected');
          }
        });
      } else {
        setState(() => bleStatus = 'Connected');
      }

      _bleSub = ble.readingStream.listen((data) {
        if (data['type'] == 'disconnected') {
          if (mounted) setState(() => bleStatus = 'Not connected');
          return;
        }
        if (data['type'] == 'connected') {
          if (mounted) setState(() => bleStatus = 'Connected');
          return;
        }

        if (data['type'] == 'live') {
          if (!mounted) return;

          final alertLevel = data['alert_level'] ?? 'safe';

          setState(() {
            currentTemp = data['temperature'];
            currentHum = data['humidity'];
            currentAlertLevel = alertLevel;
          });

          if (alertLevel != 'safe' && alertLevel != _lastAlertLevel) {
            _lastAlertLevel = alertLevel;
            _playAlarm(alertLevel);
          } else if (alertLevel == 'safe') {
            _lastAlertLevel = 'safe';
            _stopAlarm();
          }

          if (widget.deliveryId != null) {
            final now = DateTime.now();
            if (now.difference(_lastSaved).inSeconds >= 10) {
              _lastSaved = now;
              ApiService.saveSensorData(
                widget.deliveryId!,
                data['temperature'],
                data['humidity'],
                alertLevel != 'safe',
              );
            }
          }
        }
      });
    } catch (e) {
      debugPrint('BLE Error: $e');
    }
  }

  Timer? _alarmHapticTimer;

  Future<void> _playAlarm(String level) async {
    if (DateTime.now().difference(_lastBeepTime).inSeconds < 5) return;
    _lastBeepTime = DateTime.now();

    if (level == 'warning') {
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

  String formatTime(String? raw) {
    if (raw == null) return '-';
    final dt = DateTime.tryParse(raw)?.toLocal();
    if (dt == null) return raw;
    const months = [
      'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun',
      'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec',
    ];
    final hour = dt.hour % 12 == 0 ? 12 : dt.hour % 12;
    final minute = dt.minute.toString().padLeft(2, '0');
    final period = dt.hour >= 12 ? 'PM' : 'AM';
    return '${months[dt.month - 1]} ${dt.day}, ${dt.year} • $hour:$minute $period';
  }

  // -------------------------------------------------------------------------
  // BUILD
  // -------------------------------------------------------------------------
  @override
  Widget build(BuildContext context) {
    final pagedIds = _pagedDeliveryIds;
    final hasAnyData = _readingsByDelivery.isNotEmpty;
    final hasAnyMatch = _totalFiltered > 0;

    return Scaffold(
      backgroundColor: _T.bg,
      appBar: AppBar(
        titleSpacing: 16,
        centerTitle: false,
        backgroundColor: _T.bg,
        elevation: 0,
        surfaceTintColor: Colors.transparent,
        iconTheme: const IconThemeData(color: _T.text),
        title: const Text(
          'Sensor History',
          style: TextStyle(
            color: _T.text,
            fontWeight: FontWeight.w900,
            fontSize: 24,
          ),
        ),
      ),
      body: RefreshIndicator(
        color: _T.brand,
        onRefresh: () => loadHistory(),
        child: ListView(
          padding: const EdgeInsets.only(bottom: 24),
          children: [
            _buildMonitorCard(),

            // ---- Search field -------------------------------------------
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 20, 16, 0),
              child: Container(
                height: 48,
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(30),
                  border: Border.all(color: _T.border),
                ),
                child: TextField(
                  controller: _searchController,
                  onChanged: (v) => setState(() {
                    _searchQuery = v;
                    _currentPage = 1;
                  }),
                  style: const TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w500,
                  ),
                  decoration: InputDecoration(
                    hintText: 'Search by order # or retailer',
                    hintStyle: const TextStyle(fontSize: 14, color: _T.muted),
                    prefixIcon: const Icon(
                      Icons.search_rounded,
                      color: _T.muted,
                    ),
                    suffixIcon: _searchQuery.isEmpty
                        ? null
                        : IconButton(
                            icon: const Icon(
                              Icons.close_rounded,
                              size: 18,
                              color: _T.muted,
                            ),
                            onPressed: () {
                              _searchController.clear();
                              setState(() {
                                _searchQuery = '';
                                _currentPage = 1;
                              });
                            },
                          ),
                    border: InputBorder.none,
                    contentPadding: const EdgeInsets.symmetric(vertical: 14),
                  ),
                ),
              ),
            ),

            Padding(
              padding: const EdgeInsets.fromLTRB(16, 20, 16, 0),
              child: Row(
                children: [
                  _rangeChip('All', 'all'),
                  const SizedBox(width: 8),
                  _rangeChip('Today', 'today'),
                  const SizedBox(width: 8),
                  _rangeChip('This week', 'week'),
                ],
              ),
            ),

            const Padding(
              padding: EdgeInsets.fromLTRB(16, 20, 16, 8),
              child: Text(
                'Log History',
                style: TextStyle(
                  fontSize: 18,
                  fontWeight: FontWeight.w800,
                  color: _T.text,
                ),
              ),
            ),

            if (loading)
              const Padding(
                padding: EdgeInsets.all(32.0),
                child: Center(
                  child: CircularProgressIndicator(color: _T.brand),
                ),
              )
            else if (!hasAnyData)
              _buildEmptyState()
            else if (!hasAnyMatch)
              Padding(
                padding: const EdgeInsets.all(32),
                child: Center(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      const Icon(
                        Icons.search_off_rounded,
                        size: 40,
                        color: _T.muted,
                      ),
                      const SizedBox(height: 12),
                      Text(
                        'No orders match "${_searchQuery.trim()}"',
                        textAlign: TextAlign.center,
                        style: const TextStyle(fontSize: 13, color: _T.muted),
                      ),
                    ],
                  ),
                ),
              )
            else ...[
              ...pagedIds.map((dId) {
                final meta = _deliveryById[dId];
                final list = _readingsByDelivery[dId] ?? [];
                return _OrderHistoryTile(
                  deliveryId: dId,
                  meta: meta,
                  readings: list,
                  summary: _summaryFor(list),
                  isExpanded: _expandedDeliveryId == dId,
                  onToggle: () {
                    setState(() {
                      _expandedDeliveryId = _expandedDeliveryId == dId
                          ? null
                          : dId;
                    });
                  },
                  formatTime: formatTime,
                );
              }).toList(),
              if (_totalPages > 1) _buildPaginationBar(),
            ],
          ],
        ),
      ),
    );
  }

  Widget _rangeChip(String label, String value) {
    final selected = _rangeFilter == value;
    return GestureDetector(
      onTap: () {
        if (_rangeFilter == value) return;
        setState(() {
          _rangeFilter = value;
          _currentPage = 1;
          _expandedDeliveryId = null;
        });
        loadHistory();
      },
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 9),
        decoration: BoxDecoration(
          color: selected ? _T.brand : _T.surface,
          borderRadius: BorderRadius.circular(20),
          border: Border.all(color: selected ? _T.brand : _T.border),
        ),
        child: Text(
          label,
          style: TextStyle(
            fontSize: 12,
            fontWeight: FontWeight.w700,
            color: selected ? Colors.white : _T.text,
          ),
        ),
      ),
    );
  }

  Widget _buildEmptyState() {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(32),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 80,
              height: 80,
              decoration: BoxDecoration(
                color: _T.brand.withOpacity(0.08),
                shape: BoxShape.circle,
              ),
              alignment: Alignment.center,
              child: const Icon(
                Icons.sensors_off_rounded,
                size: 38,
                color: _T.brand,
              ),
            ),
            const SizedBox(height: 16),
            const Text(
              'No sensor readings yet',
              style: TextStyle(
                fontSize: 16,
                fontWeight: FontWeight.w600,
                color: _T.text,
              ),
            ),
            const SizedBox(height: 6),
            const Text(
              'Connect to the ESP32 device to start logging.',
              textAlign: TextAlign.center,
              style: TextStyle(fontSize: 13, color: _T.muted),
            ),
          ],
        ),
      ),
    );
  }

  // -------------------------------------------------------------------------
  // PAGINATION BAR
  // -------------------------------------------------------------------------
  Widget _buildPaginationBar() {
    final total = _totalPages;
    final current = _currentPage;

    int start = (current - 2).clamp(1, total);
    int end = (start + 4).clamp(1, total);
    if (end - start < 4) start = (end - 4).clamp(1, total);

    final pages = <int>[for (int i = start; i <= end; i++) i];

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 4),
      child: Column(
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              _pageArrow(
                icon: Icons.chevron_left_rounded,
                enabled: current > 1,
                onTap: () => setState(() => _currentPage = current - 1),
              ),
              const SizedBox(width: 4),
              if (start > 1) ...[_pageChip(1), if (start > 2) _ellipsis()],
              ...pages.map((p) => _pageChip(p)),
              if (end < total) ...[
                if (end < total - 1) _ellipsis(),
                _pageChip(total),
              ],
              const SizedBox(width: 4),
              _pageArrow(
                icon: Icons.chevron_right_rounded,
                enabled: current < total,
                onTap: () => setState(() => _currentPage = current + 1),
              ),
            ],
          ),
          const SizedBox(height: 8),
          _buildPageCaption(),
        ],
      ),
    );
  }

  Widget _buildPageCaption() {
    final all = _totalFiltered;
    if (all == 0) return const SizedBox.shrink();
    final from = (_currentPage - 1) * _pageSize + 1;
    final to = (_currentPage * _pageSize).clamp(0, all);
    return Text(
      'Showing $from–$to of $all order${all == 1 ? '' : 's'}',
      style: const TextStyle(fontSize: 11, color: _T.muted),
      textAlign: TextAlign.center,
    );
  }

  Widget _pageChip(int page) {
    final selected = page == _currentPage;
    return GestureDetector(
      onTap: () => setState(() => _currentPage = page),
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 150),
        margin: const EdgeInsets.symmetric(horizontal: 3),
        width: 36,
        height: 36,
        decoration: BoxDecoration(
          color: selected ? _T.brand : _T.surface,
          borderRadius: BorderRadius.circular(10),
          border: Border.all(color: selected ? _T.brand : _T.border),
        ),
        alignment: Alignment.center,
        child: Text(
          '$page',
          style: TextStyle(
            fontSize: 13,
            fontWeight: FontWeight.w800,
            color: selected ? Colors.white : _T.text,
          ),
        ),
      ),
    );
  }

  Widget _pageArrow({
    required IconData icon,
    required bool enabled,
    required VoidCallback onTap,
  }) {
    return GestureDetector(
      onTap: enabled ? onTap : null,
      child: Container(
        width: 36,
        height: 36,
        decoration: BoxDecoration(
          color: _T.surface,
          borderRadius: BorderRadius.circular(10),
          border: Border.all(color: _T.border),
        ),
        alignment: Alignment.center,
        child: Icon(
          icon,
          size: 20,
          color: enabled ? _T.text : _T.muted.withOpacity(0.4),
        ),
      ),
    );
  }

  Widget _ellipsis() {
    return const Padding(
      padding: EdgeInsets.symmetric(horizontal: 4),
      child: Text(
        '…',
        style: TextStyle(
          fontSize: 14,
          fontWeight: FontWeight.w800,
          color: _T.muted,
        ),
      ),
    );
  }

  // -------------------------------------------------------------------------
  // LIVE MONITOR CARD
  // -------------------------------------------------------------------------
  Widget _buildMonitorCard() {
    final isWarning = currentAlertLevel == 'warning';
    final isCritical = currentAlertLevel == 'critical';
    final isConnected = bleStatus == 'Connected';

    Color cardColor = _T.surface;
    Color borderColor = _T.border;
    Color textColor = _T.text;

    if (isCritical) {
      cardColor = _T.error.withOpacity(0.06);
      borderColor = _T.error.withOpacity(0.4);
      textColor = _T.error;
    } else if (isWarning) {
      cardColor = _T.warning.withOpacity(0.08);
      borderColor = _T.warning.withOpacity(0.5);
      textColor = _T.warning;
    }

    return Container(
      margin: const EdgeInsets.fromLTRB(16, 16, 16, 8),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: cardColor,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: borderColor),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(
                Icons.sensors_rounded,
                size: 18,
                color: isCritical
                    ? _T.error
                    : isWarning
                    ? _T.warning
                    : _T.brand,
              ),
              const SizedBox(width: 8),
              Text(
                'IoT Monitor',
                style: TextStyle(
                  fontWeight: FontWeight.w700,
                  fontSize: 14,
                  color: textColor,
                ),
              ),
              const Spacer(),
              _statusPill(bleStatus, currentAlertLevel),
            ],
          ),
          const SizedBox(height: 14),
          if (!isConnected)
            Column(
              children: [
                SizedBox(
                  width: double.infinity,
                  child: ElevatedButton.icon(
                    icon: const Icon(Icons.bluetooth_searching, size: 18),
                    label: const Text('Scan for ESP32 Sensor'),
                    style: ElevatedButton.styleFrom(
                      backgroundColor: _T.brand,
                      foregroundColor: Colors.white,
                      elevation: 0,
                      padding: const EdgeInsets.symmetric(vertical: 12),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(12),
                      ),
                    ),
                    onPressed: _showBluetoothScanner,
                  ),
                ),
                const SizedBox(height: 8),
                SizedBox(
                  width: double.infinity,
                  child: OutlinedButton.icon(
                    icon: const Icon(Icons.link, size: 18),
                    label: const Text('Connect to Saved Sensor'),
                    style: OutlinedButton.styleFrom(
                      foregroundColor: _T.brand,
                      side: const BorderSide(color: _T.brand),
                      padding: const EdgeInsets.symmetric(vertical: 12),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(12),
                      ),
                    ),
                    onPressed: () async {
                      final messenger = ScaffoldMessenger.of(context);
                      messenger.showSnackBar(
                        const SnackBar(
                          content: Text('Connecting to saved sensor...'),
                        ),
                      );
                      final success = await ble.connectToSavedDevice();
                      if (!mounted) return;
                      if (success) {
                        setState(() => bleStatus = 'Connected');
                      } else {
                        messenger.showSnackBar(
                          const SnackBar(
                            content: Text(
                              'Failed to connect. Make sure ESP32 is on and nearby.',
                            ),
                            backgroundColor: Colors.red,
                          ),
                        );
                      }
                    },
                  ),
                ),
              ],
            ),
          if (isConnected) ...[
            Row(
              children: [
                Expanded(
                  child: _statBlock(
                    label: 'Temperature',
                    value: currentTemp?.toStringAsFixed(1) ?? '--',
                    unit: '°C',
                    color: textColor,
                  ),
                ),
                Container(width: 1, height: 44, color: borderColor),
                Expanded(
                  child: _statBlock(
                    label: 'Humidity',
                    value: currentHum?.toStringAsFixed(1) ?? '--',
                    unit: '%',
                    color: textColor,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 12),
            TextButton.icon(
              icon: const Icon(
                Icons.bluetooth_disabled,
                color: Colors.red,
                size: 16,
              ),
              label: const Text(
                'Disconnect Sensor',
                style: TextStyle(color: Colors.red),
              ),
              onPressed: () async {
                await ble.disconnect();
                if (!mounted) return;
                setState(() => bleStatus = 'Not connected');
              },
            ),
          ],
          if (isCritical || isWarning) ...[
            const SizedBox(height: 12),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
              decoration: BoxDecoration(
                color: isCritical ? _T.error : _T.warning,
                borderRadius: BorderRadius.circular(8),
              ),
              child: Row(
                children: [
                  const Icon(
                    Icons.warning_rounded,
                    color: Colors.white,
                    size: 16,
                  ),
                  const SizedBox(width: 6),
                  Text(
                    isCritical
                        ? 'CRITICAL: Temp above 15°C'
                        : 'WARNING: Temp 10°C to 15°C',
                    style: const TextStyle(
                      color: Colors.white,
                      fontWeight: FontWeight.w600,
                      fontSize: 12,
                    ),
                  ),
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _statBlock({
    required String label,
    required String value,
    required String unit,
    required Color color,
  }) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            style: const TextStyle(
              fontSize: 11,
              color: _T.muted,
              letterSpacing: 0.4,
            ),
          ),
          const SizedBox(height: 4),
          Row(
            crossAxisAlignment: CrossAxisAlignment.baseline,
            textBaseline: TextBaseline.alphabetic,
            children: [
              Text(
                value,
                style: TextStyle(
                  fontSize: 24,
                  fontWeight: FontWeight.w700,
                  color: color,
                ),
              ),
              const SizedBox(width: 4),
              Text(unit, style: const TextStyle(fontSize: 13, color: _T.muted)),
            ],
          ),
        ],
      ),
    );
  }

  Widget _statusPill(String status, String alertLevel) {
    final connected = status.toLowerCase().contains('connected');
    final isCritical = alertLevel == 'critical';
    final isWarning = alertLevel == 'warning';

    Color color = _T.muted;
    String label = 'OFFLINE';

    if (isCritical) {
      color = _T.error;
      label = 'CRITICAL';
    } else if (isWarning) {
      color = _T.warning;
      label = 'WARNING';
    } else if (connected) {
      color = _T.success;
      label = 'LIVE';
    }

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(
        color: color.withOpacity(0.1),
        borderRadius: BorderRadius.circular(20),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 6,
            height: 6,
            decoration: BoxDecoration(color: color, shape: BoxShape.circle),
          ),
          const SizedBox(width: 6),
          Text(
            label,
            style: TextStyle(
              fontSize: 11,
              fontWeight: FontWeight.w700,
              letterSpacing: 0.6,
              color: color,
            ),
          ),
        ],
      ),
    );
  }
}

// ===========================================================================
// ORDER HISTORY TILE
// ===========================================================================
class _OrderHistoryTile extends StatelessWidget {
  final int deliveryId;
  final Map<String, dynamic>? meta;
  final List<dynamic> readings;
  final ({double? minT, double? maxT, double? minH, double? maxH, int alerts})
  summary;
  final bool isExpanded;
  final VoidCallback onToggle;
  final String Function(String?) formatTime;

  const _OrderHistoryTile({
    required this.deliveryId,
    required this.meta,
    required this.readings,
    required this.summary,
    required this.isExpanded,
    required this.onToggle,
    required this.formatTime,
  });

  Color _statusColor(String status) {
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

  String _statusLabel(String s) =>
      s.isEmpty ? 'UNKNOWN' : s.replaceAll('_', ' ').toUpperCase();

  String _headerTitle() {
    if (deliveryId == 0) return 'Unassigned Readings';
    final orderId = meta?['order_id']?.toString();
    final retailer = meta?['retailer_name']?.toString();
    if (orderId != null && retailer != null && retailer.isNotEmpty) {
      return 'Order #$orderId · $retailer';
    }
    if (orderId != null) return 'Order #$orderId';
    return 'Delivery #$deliveryId';
  }

  String _summaryLine() {
    final parts = <String>[];
    parts.add('${readings.length} reading${readings.length == 1 ? '' : 's'}');
    if (summary.minT != null && summary.maxT != null) {
      final same = (summary.minT! - summary.maxT!).abs() < 0.05;
      parts.add(
        same
            ? '${summary.minT!.toStringAsFixed(1)} °C'
            : '${summary.minT!.toStringAsFixed(1)}–${summary.maxT!.toStringAsFixed(1)} °C',
      );
    }
    if (summary.alerts > 0) {
      parts.add('${summary.alerts} alert${summary.alerts == 1 ? '' : 's'}');
    }
    final ts = readings.isNotEmpty
        ? formatTime(readings.first['reading_timestamp']?.toString())
        : null;
    if (ts != null && ts != '-') parts.add(ts);
    return parts.join(' · ');
  }

  @override
  Widget build(BuildContext context) {
    final status = (meta?['delivery_status'] ?? '').toString();
    final statusColor = _statusColor(status);
    final hasAlerts = summary.alerts > 0;

    return Container(
      margin: const EdgeInsets.fromLTRB(16, 0, 16, 10),
      decoration: BoxDecoration(
        color: _T.surface,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(
          color: hasAlerts ? _T.error.withOpacity(0.35) : _T.border,
          width: hasAlerts ? 1.5 : 1,
        ),
      ),
      child: Column(
        children: [
          Material(
            color: Colors.transparent,
            child: InkWell(
              borderRadius: BorderRadius.circular(14),
              onTap: onToggle,
              child: Padding(
                padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
                child: Row(
                  children: [
                    Container(
                      height: 36,
                      width: 36,
                      decoration: BoxDecoration(
                        color: statusColor.withOpacity(0.1),
                        borderRadius: BorderRadius.circular(10),
                      ),
                      alignment: Alignment.center,
                      child: Icon(
                        hasAlerts
                            ? Icons.warning_amber_rounded
                            : Icons.receipt_long_rounded,
                        size: 18,
                        color: hasAlerts ? _T.error : statusColor,
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            _headerTitle(),
                            style: const TextStyle(
                              fontSize: 14,
                              fontWeight: FontWeight.w800,
                              color: _T.text,
                              letterSpacing: -0.2,
                            ),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                          ),
                          const SizedBox(height: 2),
                          Text(
                            _summaryLine(),
                            style: const TextStyle(
                              fontSize: 11,
                              color: _T.muted,
                              fontWeight: FontWeight.w500,
                            ),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                          ),
                        ],
                      ),
                    ),
                    if (status.isNotEmpty)
                      Container(
                        margin: const EdgeInsets.only(left: 8),
                        padding: const EdgeInsets.symmetric(
                          horizontal: 8,
                          vertical: 4,
                        ),
                        decoration: BoxDecoration(
                          color: statusColor.withOpacity(0.1),
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: Text(
                          _statusLabel(status),
                          style: TextStyle(
                            color: statusColor,
                            fontSize: 9,
                            fontWeight: FontWeight.w800,
                            letterSpacing: 0.5,
                          ),
                        ),
                      ),
                    AnimatedRotation(
                      turns: isExpanded ? 0.5 : 0.0,
                      duration: const Duration(milliseconds: 200),
                      child: const Icon(
                        Icons.keyboard_arrow_down_rounded,
                        color: _T.muted,
                        size: 22,
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
          AnimatedSize(
            duration: const Duration(milliseconds: 220),
            curve: Curves.easeInOut,
            alignment: Alignment.topCenter,
            child: isExpanded
                ? Column(
                    children: [
                      Container(
                        height: 1,
                        margin: const EdgeInsets.symmetric(horizontal: 14),
                        color: _T.border,
                      ),
                      const SizedBox(height: 10),
                      if (readings.isEmpty)
                        Padding(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 14,
                            vertical: 16,
                          ),
                          child: Row(
                            children: [
                              const Icon(
                                Icons.sensors_off_rounded,
                                size: 16,
                                color: _T.muted,
                              ),
                              const SizedBox(width: 8),
                              Text(
                                'No readings captured for this order yet.',
                                style: TextStyle(
                                  fontSize: 12,
                                  color: _T.muted,
                                  fontStyle: FontStyle.italic,
                                ),
                              ),
                            ],
                          ),
                        )
                      else
                        Padding(
                          padding: const EdgeInsets.fromLTRB(10, 0, 10, 10),
                          child: Column(
                            children: readings
                                .map(
                                  (r) => _ReadingCard(
                                    reading: r,
                                    formatTime: formatTime,
                                  ),
                                )
                                .toList(),
                          ),
                        ),
                    ],
                  )
                : const SizedBox(width: double.infinity),
          ),
        ],
      ),
    );
  }
}

// ===========================================================================
// INDIVIDUAL READING CARD
// ===========================================================================
class _ReadingCard extends StatelessWidget {
  final dynamic reading;
  final String Function(String?) formatTime;

  const _ReadingCard({required this.reading, required this.formatTime});

  @override
  Widget build(BuildContext context) {
    final r = reading;
    final temp = double.tryParse(r['temperature']?.toString() ?? '0') ?? 0.0;
    final isCritical = temp > 15.0;
    final isWarning = temp >= 10.0 && !isCritical;

    return Container(
      margin: const EdgeInsets.only(top: 8),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: _T.bg,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(
          color: isCritical
              ? _T.error.withOpacity(0.5)
              : isWarning
              ? _T.warning.withOpacity(0.5)
              : _T.border,
          width: (isCritical || isWarning) ? 1.5 : 1,
        ),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(
                isCritical
                    ? Icons.warning_amber_rounded
                    : isWarning
                    ? Icons.warning_rounded
                    : Icons.thermostat_rounded,
                size: 15,
                color: isCritical
                    ? _T.error
                    : isWarning
                    ? _T.warning
                    : _T.brand,
              ),
              const SizedBox(width: 6),
              Expanded(
                child: Text(
                  formatTime(r['reading_timestamp']),
                  style: const TextStyle(
                    color: _T.muted,
                    fontSize: 12,
                    fontWeight: FontWeight.w500,
                  ),
                ),
              ),
              if (isCritical || isWarning)
                Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 7,
                    vertical: 3,
                  ),
                  decoration: BoxDecoration(
                    color: isCritical
                        ? _T.error.withOpacity(0.1)
                        : _T.warning.withOpacity(0.1),
                    borderRadius: BorderRadius.circular(20),
                  ),
                  child: Text(
                    isCritical ? 'CRITICAL' : 'WARNING',
                    style: TextStyle(
                      color: isCritical ? _T.error : _T.warning,
                      fontWeight: FontWeight.w800,
                      fontSize: 9,
                      letterSpacing: 0.5,
                    ),
                  ),
                ),
            ],
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              Expanded(
                child: _metric(
                  label: 'Temperature',
                  value: '${r['temperature']}',
                  unit: '°C',
                  color: isCritical
                      ? _T.error
                      : isWarning
                      ? _T.warning
                      : _T.text,
                ),
              ),
              Container(width: 1, height: 28, color: _T.border),
              Expanded(
                child: _metric(
                  label: 'Humidity',
                  value: '${r['humidity']}',
                  unit: '%',
                  color: _T.text,
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _metric({
    required String label,
    required String value,
    required String unit,
    required Color color,
  }) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            style: const TextStyle(
              fontSize: 10,
              color: _T.muted,
              letterSpacing: 0.4,
            ),
          ),
          const SizedBox(height: 2),
          Row(
            crossAxisAlignment: CrossAxisAlignment.baseline,
            textBaseline: TextBaseline.alphabetic,
            children: [
              Text(
                value,
                style: TextStyle(
                  fontSize: 17,
                  fontWeight: FontWeight.w700,
                  color: color,
                ),
              ),
              const SizedBox(width: 3),
              Text(unit, style: const TextStyle(fontSize: 12, color: _T.muted)),
            ],
          ),
        ],
      ),
    );
  }
}
