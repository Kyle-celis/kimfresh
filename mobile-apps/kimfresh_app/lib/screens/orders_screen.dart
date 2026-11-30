import 'dart:async';
import 'package:flutter/material.dart';
import '../services/api.dart';
import '../services/notification_service.dart';
import '../theme/colors.dart';
import 'order_tracking_map_screen.dart';
import 'order_sensor_log_sheet.dart';

class _T {
  static const brand = AppColors.brand;
  static const bg = AppColors.background;
  static const surface = AppColors.surface;
  static const border = AppColors.border;
  static const text = AppColors.text;
  static const muted = AppColors.muted;
  static const success = AppColors.success;
  static const error = AppColors.error;
  static const warning = AppColors.warning;
  static const info = AppColors.info;
  static const purple = AppColors.purple;
}

class _OrdersFilterState {
  /// 'all' | 'pending' | 'in_transit' | 'delivered'
  String status = 'all';

  /// 'all' | 'today' | '7d' | '30d' | 'custom'
  String dateRange = 'all';
  DateTime? customFrom;
  DateTime? customTo;

  bool get hasActive => status != 'all' || dateRange != 'all';

  int get activeCount {
    int n = 0;
    if (status != 'all') n++;
    if (dateRange != 'all') n++;
    return n;
  }

  _OrdersFilterState copy() => _OrdersFilterState()
    ..status = status
    ..dateRange = dateRange
    ..customFrom = customFrom
    ..customTo = customTo;
}

class OrdersScreen extends StatefulWidget {
  final int retailerId;
  final String? retailerName;

  OrdersScreen({Key? key, required this.retailerId, this.retailerName})
    : super(key: key);

  @override
  _OrdersScreenState createState() => _OrdersScreenState();
}

class _OrdersScreenState extends State<OrdersScreen> {
  List<dynamic> orders = [];
  bool _loading = true;

  // Delivery-status notifications are derived from the order list polled below.
  Timer? _orderPollTimer;
  bool _statusBaselineReady = false;
  final Map<int, String> _orderStatuses = {};
  final Set<int> _notifiedNoRider = {};
  final Set<int> _notifiedDelay = {};
  final Set<int> _notifiedRider = {};

  final _OrdersFilterState _filters = _OrdersFilterState();
  String _query = '';

  String? _expandedOrderId;

  int _currentPage = 1;
  final int _itemsPerPage = 10;

  final TextEditingController _searchController = TextEditingController();
  final FocusNode _searchFocusNode = FocusNode();

  @override
  void initState() {
    super.initState();
    unawaited(NotificationService.init());
    loadOrders();
    _orderPollTimer = Timer.periodic(
      const Duration(seconds: 30),
      (_) => loadOrders(silent: true),
    );
  }

  @override
  void dispose() {
    _orderPollTimer?.cancel();
    _searchController.dispose();
    _searchFocusNode.dispose();
    super.dispose();
  }

  Future<void> loadOrders({bool silent = false}) async {
    if (!silent) setState(() => _loading = true);
    final data = await ApiService.getOrders(widget.retailerId);
    if (!mounted) return;
    _handleOrderNotifications(data);
    setState(() {
      orders = data;
      _loading = false;
      if (!silent) _currentPage = 1;
      final total = (_filteredOrders.length / _itemsPerPage).ceil();
      if (total > 0 && _currentPage > total) _currentPage = total;
    });
  }

  // ── Delivery-status notifications ────────────────────────────
  void _notifyOrder(int orderId, String status, String title, String body) {
    unawaited(NotificationService.showOrderUpdate(
      orderId: orderId,
      status: status,
      title: title,
      body: body,
    ));
  }

  void _handleOrderNotifications(List<dynamic> data) {
    final now = DateTime.now();

    for (final raw in data) {
      if (raw is! Map) continue;
      final order = Map<String, dynamic>.from(raw);
      final orderId = int.tryParse(order['order_id']?.toString() ?? '');
      if (orderId == null) continue;

      final status = (order['order_status'] ?? 'pending').toString();
      final driver = (order['driver_name'] ?? '').toString().trim();
      final previous = _orderStatuses[orderId];
      final active = status == 'approved' ||
          status == 'waiting_for_pickup' ||
          status == 'in_transit';
      final activeWithoutRider = active && driver.isEmpty;

      // First load is only a baseline; do not fire old events on app open.
      if (!_statusBaselineReady) {
        _orderStatuses[orderId] = status;
        if (driver.isNotEmpty) _notifiedRider.add(orderId);
        if (activeWithoutRider) _notifiedNoRider.add(orderId);
        continue;
      }

      // A rider was just attached to an active order.
      if (active && driver.isNotEmpty && !_notifiedRider.contains(orderId)) {
        _notifiedRider.add(orderId);
        _notifyOrder(
          orderId,
          status,
          'Rider assigned to order #$orderId',
          '$driver is handling your delivery.',
        );
      }

      if (previous != null && previous != status) {
        if (status == 'approved' || status == 'confirmed') {
          if (driver.isEmpty) {
            _notifiedNoRider.add(orderId);
            _notifyOrder(
              orderId,
              status,
              'Order #$orderId approved',
              'No delivery rider has been assigned yet. We are looking for one.',
            );
          }
        } else if (status == 'rejected') {
          final reason = (order['rejection_reason'] ?? '').toString().trim();
          _notifyOrder(
            orderId,
            status,
            'Order #$orderId rejected',
            reason.isNotEmpty
                ? reason
                : 'Please contact KimFresh for more details.',
          );
        } else if (status == 'delivered') {
          _notifyOrder(
            orderId,
            status,
            'Order #$orderId delivered',
            'Your order has arrived. Thank you!',
          );
        }
      }

      // Still no rider after the status change.
      if (activeWithoutRider && !_notifiedNoRider.contains(orderId)) {
        _notifiedNoRider.add(orderId);
        _notifyOrder(
          orderId,
          status,
          'Waiting for a rider',
          'Order #$orderId has no delivery rider yet.',
        );
      }

      // No rider for 10+ minutes: warn the retailer about a possible delay.
      if (activeWithoutRider && !_notifiedDelay.contains(orderId)) {
        final placedAt = DateTime.tryParse(order['order_date']?.toString() ?? '');
        if (placedAt != null &&
            now.difference(placedAt.toLocal()).inMinutes >= 10) {
          _notifiedDelay.add(orderId);
          _notifyOrder(
            orderId,
            status,
            'Delivery may be delayed',
            'No rider is available for order #$orderId yet. We are working on it.',
          );
        }
      }

      _orderStatuses[orderId] = status;
    }

    _statusBaselineReady = true;
  }

  // ── Status helpers ─────────────────────────────────────────
  Color _statusColor(String? s) {
    switch (s) {
      case 'pending':
        return _T.warning;
      case 'confirmed':
      case 'approved':
        return _T.purple;
      case 'in_transit':
        return _T.info;
      case 'delivered':
        return _T.success;
      case 'cancelled':
      case 'rejected':
        return _T.error;
      default:
        return _T.muted;
    }
  }

  IconData _statusIcon(String? s) {
    switch (s) {
      case 'pending':
        return Icons.schedule_rounded;
      case 'confirmed':
      case 'approved':
        return Icons.verified_outlined;
      case 'in_transit':
        return Icons.local_shipping_outlined;
      case 'delivered':
        return Icons.check_circle_outline_rounded;
      case 'cancelled':
      case 'rejected':
        return Icons.cancel_outlined;
      default:
        return Icons.receipt_long_outlined;
    }
  }

  String _pretty(String? s) {
    switch (s) {
      case 'in_transit':
        return 'In transit';
      case 'pending':
        return 'Pending';
      case 'confirmed':
      case 'approved':
        return 'Confirmed';
      case 'delivered':
        return 'Delivered';
      case 'rejected':
        return 'Rejected';
      case 'cancelled':
        return 'Cancelled';
      default:
        return (s ?? 'Unknown');
    }
  }

  // ── Cancel eligibility ─────────────────────────────────────
  bool _canCancel(dynamic order) {
    final s = order['order_status'];
    return s == 'pending' || s == 'approved';
  }

  Future<void> _cancelOrder(dynamic order) async {
    final confirm = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
        title: const Text('Cancel Order?'),
        content: const Text('Are you sure you want to cancel this order?'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const Text('No', style: TextStyle(color: _T.text)),
          ),
          TextButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Yes, Cancel', style: TextStyle(color: _T.error)),
          ),
        ],
      ),
    );

    if (confirm != true) return;

    final res = await ApiService.cancelOrder(
      int.tryParse(order['order_id'].toString()) ?? 0,
    );

    if (!mounted) return;

    if (res['success'] == true) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Order cancelled successfully'),
          backgroundColor: _T.success,
        ),
      );
      loadOrders();
    } else {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(res['message'] ?? 'Failed to cancel'),
          backgroundColor: _T.error,
        ),
      );
    }
  }

  // ── Filtering ─────────────────────────────────────────────
  (DateTime, DateTime)? _dateRangeBounds() {
    final now = DateTime.now();
    switch (_filters.dateRange) {
      case 'today':
        return (DateTime(now.year, now.month, now.day), now);
      case '7d':
        return (now.subtract(const Duration(days: 7)), now);
      case '30d':
        return (now.subtract(const Duration(days: 30)), now);
      case 'custom':
        if (_filters.customFrom == null || _filters.customTo == null) {
          return null;
        }
        return (
          _filters.customFrom!,
          _filters.customTo!.add(const Duration(days: 1)),
        );
      default:
        return null;
    }
  }

  List<dynamic> get _filteredOrders {
    Iterable<dynamic> list = orders;

    if (_filters.status != 'all') {
      list = list.where(
        (o) => (o['order_status'] ?? 'pending') == _filters.status,
      );
    }

    final bounds = _dateRangeBounds();
    if (bounds != null) {
      list = list.where((o) {
        final dt = DateTime.tryParse('${o['order_date'] ?? ''}');
        if (dt == null) return false;
        return !dt.isBefore(bounds.$1) && !dt.isAfter(bounds.$2);
      });
    }

    final q = _query.trim().toLowerCase();
    if (q.isNotEmpty) {
      list = list.where((o) {
        final id = '${o['order_id'] ?? ''}'.toLowerCase();
        final pname = '${o['product_name'] ?? ''}'.toLowerCase();
        return id.contains(q) || pname.contains(q);
      });
    }

    return list.toList();
  }

  List<dynamic> get _paginatedOrders {
    final filtered = _filteredOrders;
    final startIndex = (_currentPage - 1) * _itemsPerPage;
    final endIndex = startIndex + _itemsPerPage;
    if (startIndex >= filtered.length) return [];
    return filtered.sublist(
      startIndex,
      endIndex > filtered.length ? filtered.length : endIndex,
    );
  }

  int get _totalPages => (_filteredOrders.length / _itemsPerPage).ceil();

  int _countFor(String s) {
    if (s == 'all') return orders.length;
    return orders.where((o) => (o['order_status'] ?? 'pending') == s).length;
  }

  void _openTracking(dynamic order) {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: _T.surface,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      builder: (_) => _TrackingSheet(order: order, onRefresh: loadOrders),
    );
  }

  bool _canViewReceipt(dynamic order) {
    const ready = {'approved', 'waiting_for_pickup', 'in_transit', 'delivered'};
    return ready.contains(order['order_status']);
  }

  void _openReceipt(dynamic order) {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => _ReceiptSheet(
        order: order,
        retailerId: widget.retailerId,
        retailerName: widget.retailerName,
      ),
    );
  }

  // ── Filter sheet ──────────────────────────────────────────
  Future<void> _showFilterSheet() async {
    final result = await showModalBottomSheet<_OrdersFilterState>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) {
        final draft = _filters.copy();

        return StatefulBuilder(
          builder: (context, setSheet) {
            Widget chip(String label, bool selected, VoidCallback onTap) {
              return GestureDetector(
                onTap: onTap,
                child: Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 14,
                    vertical: 8,
                  ),
                  decoration: BoxDecoration(
                    color: selected ? _T.brand : _T.brand.withOpacity(0.08),
                    borderRadius: BorderRadius.circular(20),
                  ),
                  child: Text(
                    label,
                    style: TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w700,
                      color: selected ? Colors.white : _T.brand,
                    ),
                  ),
                ),
              );
            }

            Widget sectionTitle(String text) => Padding(
              padding: const EdgeInsets.only(bottom: 8, top: 4),
              child: Text(
                text,
                style: const TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w800,
                  color: _T.text,
                ),
              ),
            );

            String dateLabel(DateTime d) =>
                '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

            return Container(
              decoration: const BoxDecoration(
                color: _T.surface,
                borderRadius: BorderRadius.vertical(top: Radius.circular(32)),
              ),
              padding: EdgeInsets.only(
                left: 24,
                right: 24,
                top: 16,
                bottom: MediaQuery.of(context).viewInsets.bottom + 24,
              ),
              child: SingleChildScrollView(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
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
                        const Text(
                          'Filter',
                          style: TextStyle(
                            fontSize: 20,
                            fontWeight: FontWeight.w800,
                            letterSpacing: -0.5,
                          ),
                        ),
                        const Spacer(),
                        TextButton(
                          onPressed: () {
                            setSheet(() {
                              draft
                                ..status = 'all'
                                ..dateRange = 'all'
                                ..customFrom = null
                                ..customTo = null;
                            });
                          },
                          child: const Text(
                            'Reset',
                            style: TextStyle(
                              color: _T.brand,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 8),
                    sectionTitle('Status'),
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: [
                        chip('All', draft.status == 'all', () {
                          setSheet(() => draft.status = 'all');
                        }),
                        chip('Pending', draft.status == 'pending', () {
                          setSheet(() => draft.status = 'pending');
                        }),
                        chip('In transit', draft.status == 'in_transit', () {
                          setSheet(() => draft.status = 'in_transit');
                        }),
                        chip('Delivered', draft.status == 'delivered', () {
                          setSheet(() => draft.status = 'delivered');
                        }),
                      ],
                    ),
                    const SizedBox(height: 20),
                    sectionTitle('Date'),
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: [
                        chip('All time', draft.dateRange == 'all', () {
                          setSheet(() => draft.dateRange = 'all');
                        }),
                        chip('Today', draft.dateRange == 'today', () {
                          setSheet(() => draft.dateRange = 'today');
                        }),
                        chip('Last 7 days', draft.dateRange == '7d', () {
                          setSheet(() => draft.dateRange = '7d');
                        }),
                        chip('Last 30 days', draft.dateRange == '30d', () {
                          setSheet(() => draft.dateRange = '30d');
                        }),
                        chip('Custom', draft.dateRange == 'custom', () {
                          setSheet(() => draft.dateRange = 'custom');
                        }),
                      ],
                    ),
                    if (draft.dateRange == 'custom') ...[
                      const SizedBox(height: 12),
                      Row(
                        children: [
                          Expanded(
                            child: OutlinedButton.icon(
                              icon: const Icon(Icons.event_outlined, size: 16),
                              label: Text(
                                draft.customFrom == null
                                    ? 'From'
                                    : dateLabel(draft.customFrom!),
                                style: const TextStyle(fontSize: 12),
                              ),
                              style: OutlinedButton.styleFrom(
                                foregroundColor: _T.brand,
                                side: BorderSide(
                                  color: _T.brand.withOpacity(0.4),
                                ),
                                shape: RoundedRectangleBorder(
                                  borderRadius: BorderRadius.circular(12),
                                ),
                                padding: const EdgeInsets.symmetric(
                                  vertical: 12,
                                ),
                              ),
                              onPressed: () async {
                                final picked = await showDatePicker(
                                  context: context,
                                  initialDate:
                                      draft.customFrom ??
                                      DateTime.now().subtract(
                                        const Duration(days: 7),
                                      ),
                                  firstDate: DateTime.now().subtract(
                                    const Duration(days: 365),
                                  ),
                                  lastDate: DateTime.now(),
                                );
                                if (picked != null) {
                                  setSheet(() {
                                    draft.customFrom = picked;
                                    if (draft.customTo != null &&
                                        draft.customTo!.isBefore(picked)) {
                                      draft.customTo = picked;
                                    }
                                  });
                                }
                              },
                            ),
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: OutlinedButton.icon(
                              icon: const Icon(
                                Icons.event_available_outlined,
                                size: 16,
                              ),
                              label: Text(
                                draft.customTo == null
                                    ? 'To'
                                    : dateLabel(draft.customTo!),
                                style: const TextStyle(fontSize: 12),
                              ),
                              style: OutlinedButton.styleFrom(
                                foregroundColor: _T.brand,
                                side: BorderSide(
                                  color: _T.brand.withOpacity(0.4),
                                ),
                                shape: RoundedRectangleBorder(
                                  borderRadius: BorderRadius.circular(12),
                                ),
                                padding: const EdgeInsets.symmetric(
                                  vertical: 12,
                                ),
                              ),
                              onPressed: () async {
                                final picked = await showDatePicker(
                                  context: context,
                                  initialDate: draft.customTo ?? DateTime.now(),
                                  firstDate:
                                      draft.customFrom ??
                                      DateTime.now().subtract(
                                        const Duration(days: 365),
                                      ),
                                  lastDate: DateTime.now(),
                                );
                                if (picked != null) {
                                  setSheet(() => draft.customTo = picked);
                                }
                              },
                            ),
                          ),
                        ],
                      ),
                    ],
                    const SizedBox(height: 24),
                    Row(
                      children: [
                        Expanded(
                          child: OutlinedButton(
                            onPressed: () => Navigator.pop(ctx),
                            style: OutlinedButton.styleFrom(
                              padding: const EdgeInsets.symmetric(vertical: 16),
                              shape: RoundedRectangleBorder(
                                borderRadius: BorderRadius.circular(16),
                              ),
                              side: const BorderSide(color: _T.border),
                            ),
                            child: const Text(
                              'Cancel',
                              style: TextStyle(
                                color: _T.text,
                                fontWeight: FontWeight.bold,
                              ),
                            ),
                          ),
                        ),
                        const SizedBox(width: 16),
                        Expanded(
                          flex: 2,
                          child: ElevatedButton(
                            onPressed: () => Navigator.pop(ctx, draft),
                            style: ElevatedButton.styleFrom(
                              backgroundColor: _T.brand,
                              foregroundColor: Colors.white,
                              elevation: 0,
                              padding: const EdgeInsets.symmetric(vertical: 16),
                              shape: RoundedRectangleBorder(
                                borderRadius: BorderRadius.circular(16),
                              ),
                            ),
                            child: const Text(
                              'Apply',
                              style: TextStyle(
                                fontWeight: FontWeight.bold,
                                fontSize: 15,
                              ),
                            ),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            );
          },
        );
      },
    );

    if (result != null) {
      setState(() {
        _filters
          ..status = result.status
          ..dateRange = result.dateRange
          ..customFrom = result.customFrom
          ..customTo = result.customTo;
        _currentPage = 1;
        _expandedOrderId = null;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: _T.bg,
      body: SafeArea(
        bottom: false,
        child: Column(
          children: [
            _header(),
            _searchRow(),
            Expanded(
              child: _loading
                  ? const Center(
                      child: CircularProgressIndicator(color: _T.brand),
                    )
                  : orders.isEmpty
                  ? _empty()
                  : RefreshIndicator(
                      color: _T.brand,
                      onRefresh: loadOrders,
                      child: _paginatedOrders.isEmpty
                          ? _emptyFiltered()
                          : ListView.builder(
                              padding: const EdgeInsets.fromLTRB(20, 8, 20, 24),
                              itemCount: _paginatedOrders.length + 1,
                              itemBuilder: (_, i) {
                                if (i == _paginatedOrders.length) {
                                  return _buildPaginationControls();
                                }
                                final order = _paginatedOrders[i];
                                final orderId = order['order_id'].toString();
                                final isExpanded = _expandedOrderId == orderId;
                                return _OrderCard(
                                  order: order,
                                  isExpanded: isExpanded,
                                  onTap: () => setState(() {
                                    _expandedOrderId = isExpanded
                                        ? null
                                        : orderId;
                                  }),
                                  statusColor: _statusColor(
                                    order['order_status'],
                                  ),
                                  statusIcon: _statusIcon(
                                    order['order_status'],
                                  ),
                                  prettyStatus: _pretty(order['order_status']),
                                  onTrack: () => _openTracking(order),
                                  onReceipt: _canViewReceipt(order)
                                      ? () => _openReceipt(order)
                                      : null,
                                  onCancel: _canCancel(order)
                                      ? () => _cancelOrder(order)
                                      : null,
                                );
                              },
                            ),
                    ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _header() {
    return Padding(
      padding: const EdgeInsets.fromLTRB(20, 16, 20, 12),
      child: Row(
        children: [
          if (Navigator.canPop(context))
            GestureDetector(
              onTap: () => Navigator.pop(context),
              child: Container(
                height: 40,
                width: 40,
                margin: const EdgeInsets.only(right: 10),
                decoration: BoxDecoration(
                  color: Colors.white,
                  shape: BoxShape.circle,
                  border: Border.all(color: _T.border),
                ),
                alignment: Alignment.center,
                child: const Icon(
                  Icons.arrow_back_ios_new_rounded,
                  color: _T.text,
                  size: 16,
                ),
              ),
            ),
          Container(
            height: 40,
            width: 40,
            decoration: const BoxDecoration(
              color: _T.brand,
              shape: BoxShape.circle,
            ),
            alignment: Alignment.center,
            child: const Icon(
              Icons.receipt_long_rounded,
              color: Colors.white,
              size: 20,
            ),
          ),
          const SizedBox(width: 12),
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text(
                'My Orders',
                style: TextStyle(
                  fontSize: 16,
                  fontWeight: FontWeight.w900,
                  color: _T.text,
                  letterSpacing: 0.3,
                ),
              ),
              Text(
                '${orders.length} total order${orders.length == 1 ? '' : 's'}',
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w500,
                  color: _T.muted.withOpacity(0.9),
                ),
              ),
            ],
          ),
          const Spacer(),
          if (widget.retailerName != null && widget.retailerName!.isNotEmpty)
            Container(
              height: 40,
              width: 40,
              decoration: const BoxDecoration(
                color: _T.brand,
                shape: BoxShape.circle,
              ),
              alignment: Alignment.center,
              child: Text(
                widget.retailerName![0].toUpperCase(),
                style: const TextStyle(
                  color: Colors.white,
                  fontWeight: FontWeight.bold,
                  fontSize: 18,
                ),
              ),
            ),
        ],
      ),
    );
  }

  Widget _searchRow() {
    return Padding(
      padding: const EdgeInsets.fromLTRB(20, 0, 20, 12),
      child: Row(
        children: [
          Expanded(
            child: Container(
              height: 48,
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(30),
                border: Border.all(color: _T.border),
              ),
              child: TextField(
                controller: _searchController,
                focusNode: _searchFocusNode,
                onChanged: (v) => setState(() {
                  _query = v;
                  _currentPage = 1;
                  _expandedOrderId = null;
                }),
                style: const TextStyle(
                  fontSize: 14,
                  fontWeight: FontWeight.w500,
                ),
                decoration: const InputDecoration(
                  hintText: 'Search order # or product',
                  hintStyle: TextStyle(fontSize: 14, color: _T.muted),
                  prefixIcon: Icon(Icons.search_rounded, color: _T.muted),
                  border: InputBorder.none,
                  contentPadding: EdgeInsets.symmetric(vertical: 14),
                ),
              ),
            ),
          ),
          const SizedBox(width: 12),
          GestureDetector(
            onTap: _showFilterSheet,
            child: Container(
              height: 48,
              width: 48,
              decoration: BoxDecoration(
                color: _filters.hasActive ? _T.brand : Colors.white,
                borderRadius: BorderRadius.circular(30),
                border: Border.all(color: _T.border),
              ),
              child: Stack(
                alignment: Alignment.center,
                children: [
                  Icon(
                    Icons.tune_rounded,
                    color: _filters.hasActive ? Colors.white : _T.text,
                  ),
                  if (_filters.activeCount > 0)
                    Positioned(
                      right: 8,
                      top: 8,
                      child: Container(
                        padding: const EdgeInsets.all(3),
                        decoration: const BoxDecoration(
                          color: Colors.white,
                          shape: BoxShape.circle,
                        ),
                        constraints: const BoxConstraints(
                          minWidth: 14,
                          minHeight: 14,
                        ),
                        alignment: Alignment.center,
                        child: Text(
                          '${_filters.activeCount}',
                          style: const TextStyle(
                            fontSize: 9,
                            fontWeight: FontWeight.w900,
                            color: _T.brand,
                          ),
                        ),
                      ),
                    ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildPaginationControls() {
    if (_totalPages <= 1) return const SizedBox.shrink();

    return Container(
      margin: const EdgeInsets.only(top: 8, bottom: 32),
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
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
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          TextButton.icon(
            onPressed: _currentPage > 1
                ? () {
                    setState(() {
                      _currentPage--;
                      _expandedOrderId = null;
                    });
                  }
                : null,
            icon: const Icon(Icons.chevron_left_rounded, size: 20),
            label: const Text('Previous'),
            style: TextButton.styleFrom(foregroundColor: _T.brand),
          ),
          Text(
            '$_currentPage / $_totalPages',
            style: const TextStyle(
              fontSize: 12,
              fontWeight: FontWeight.w700,
              color: _T.text,
            ),
          ),
          TextButton.icon(
            onPressed: _currentPage < _totalPages
                ? () {
                    setState(() {
                      _currentPage++;
                      _expandedOrderId = null;
                    });
                  }
                : null,
            label: const Text('Next'),
            icon: const Icon(Icons.chevron_right_rounded, size: 20),
            style: TextButton.styleFrom(foregroundColor: _T.brand),
          ),
        ],
      ),
    );
  }

  Widget _empty() {
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.symmetric(horizontal: 20),
      children: [
        SizedBox(height: MediaQuery.of(context).size.height * 0.18),
        Center(
          child: Column(
            children: [
              Container(
                height: 72,
                width: 72,
                decoration: BoxDecoration(
                  color: _T.brand.withOpacity(0.06),
                  shape: BoxShape.circle,
                ),
                child: Icon(
                  Icons.receipt_long_outlined,
                  size: 32,
                  color: _T.brand.withOpacity(0.7),
                ),
              ),
              const SizedBox(height: 16),
              const Text(
                'No orders yet',
                style: TextStyle(
                  fontSize: 16,
                  fontWeight: FontWeight.w700,
                  color: _T.text,
                ),
              ),
              const SizedBox(height: 4),
              const Text(
                'Your orders will appear here.',
                style: TextStyle(fontSize: 13, color: _T.muted),
              ),
              const SizedBox(height: 20),
              SizedBox(
                height: 40,
                child: OutlinedButton.icon(
                  onPressed: loadOrders,
                  icon: const Icon(Icons.refresh_rounded, size: 16),
                  label: const Text('Refresh'),
                  style: OutlinedButton.styleFrom(
                    foregroundColor: _T.brand,
                    side: BorderSide(color: _T.brand.withOpacity(0.4)),
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(20),
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _emptyFiltered() {
    String desc;
    if (_query.trim().isNotEmpty) {
      desc = 'No orders match your search';
    } else {
      final parts = <String>[];
      if (_filters.status != 'all') {
        parts.add(_pretty(_filters.status));
      }
      switch (_filters.dateRange) {
        case 'today':
          parts.add('today');
          break;
        case '7d':
          parts.add('last 7 days');
          break;
        case '30d':
          parts.add('last 30 days');
          break;
        case 'custom':
          parts.add('selected date range');
          break;
      }
      desc = parts.isEmpty ? 'No orders' : 'No ${parts.join(' • ')} orders';
    }

    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.symmetric(horizontal: 20),
      children: [
        SizedBox(height: MediaQuery.of(context).size.height * 0.18),
        Center(
          child: Column(
            children: [
              Container(
                height: 72,
                width: 72,
                decoration: BoxDecoration(
                  color: _T.brand.withOpacity(0.06),
                  shape: BoxShape.circle,
                ),
                child: Icon(
                  Icons.filter_alt_off_outlined,
                  size: 32,
                  color: _T.brand.withOpacity(0.7),
                ),
              ),
              const SizedBox(height: 16),
              Text(
                desc,
                textAlign: TextAlign.center,
                style: const TextStyle(
                  fontSize: 16,
                  fontWeight: FontWeight.w700,
                  color: _T.text,
                ),
              ),
              const SizedBox(height: 4),
              const Text(
                'Try different filters.',
                style: TextStyle(fontSize: 13, color: _T.muted),
              ),
              const SizedBox(height: 20),
              TextButton(
                onPressed: () => setState(() {
                  _filters
                    ..status = 'all'
                    ..dateRange = 'all'
                    ..customFrom = null
                    ..customTo = null;
                  _query = '';
                  _searchController.clear();
                  _currentPage = 1;
                  _expandedOrderId = null;
                }),
                style: TextButton.styleFrom(foregroundColor: _T.brand),
                child: const Text('Clear filters'),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

// ============================================================
// COLLAPSIBLE ORDER CARD (dashboard-styled, with inline Cancel)
// ============================================================
class _OrderCard extends StatelessWidget {
  final dynamic order;
  final bool isExpanded;
  final VoidCallback onTap;
  final Color statusColor;
  final IconData statusIcon;
  final String prettyStatus;
  final VoidCallback onTrack;
  final VoidCallback? onReceipt;
  final VoidCallback? onCancel;

  const _OrderCard({
    required this.order,
    required this.isExpanded,
    required this.onTap,
    required this.statusColor,
    required this.statusIcon,
    required this.prettyStatus,
    required this.onTrack,
    this.onReceipt,
    this.onCancel,
  });

  @override
  Widget build(BuildContext context) {
    final o = order;

    return Container(
      margin: const EdgeInsets.only(bottom: 16),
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
      child: ClipRRect(
        borderRadius: BorderRadius.circular(16),
        child: Material(
          color: Colors.transparent,
          child: InkWell(
            onTap: onTap,
            child: Column(
              children: [
                Container(height: 4, color: statusColor),
                Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Expanded(
                            child: Text(
                              'Order #${o['order_id']}',
                              style: const TextStyle(
                                fontSize: 15,
                                fontWeight: FontWeight.w700,
                                color: _T.text,
                              ),
                            ),
                          ),
                          Container(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 10,
                              vertical: 5,
                            ),
                            decoration: BoxDecoration(
                              color: statusColor.withOpacity(0.10),
                              borderRadius: BorderRadius.circular(20),
                            ),
                            child: Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Icon(statusIcon, size: 12, color: statusColor),
                                const SizedBox(width: 4),
                                Text(
                                  prettyStatus,
                                  style: TextStyle(
                                    color: statusColor,
                                    fontSize: 11,
                                    fontWeight: FontWeight.w700,
                                  ),
                                ),
                              ],
                            ),
                          ),
                          const SizedBox(width: 8),
                          Icon(
                            isExpanded
                                ? Icons.keyboard_arrow_up_rounded
                                : Icons.keyboard_arrow_down_rounded,
                            color: _T.muted,
                          ),
                        ],
                      ),

                      AnimatedCrossFade(
                        firstChild: const SizedBox(
                          width: double.infinity,
                          height: 0,
                        ),
                        secondChild: Padding(
                          padding: const EdgeInsets.only(top: 16),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              const Divider(height: 1, color: _T.border),
                              const SizedBox(height: 16),

                              if (o['order_date'] != null)
                                Row(
                                  children: [
                                    const Icon(
                                      Icons.calendar_today_outlined,
                                      size: 14,
                                      color: _T.muted,
                                    ),
                                    const SizedBox(width: 8),
                                    Text(
                                      '${o['order_date']}',
                                      style: const TextStyle(
                                        fontSize: 13,
                                        color: _T.muted,
                                      ),
                                    ),
                                  ],
                                ),

                              const SizedBox(height: 12),

                              if (o['product_name'] != null)
                                Container(
                                  padding: const EdgeInsets.symmetric(
                                    horizontal: 10,
                                    vertical: 8,
                                  ),
                                  decoration: BoxDecoration(
                                    color: _T.bg,
                                    borderRadius: BorderRadius.circular(10),
                                  ),
                                  child: Row(
                                    children: [
                                      Container(
                                        height: 32,
                                        width: 32,
                                        decoration: BoxDecoration(
                                          color: _T.brand.withOpacity(0.08),
                                          borderRadius: BorderRadius.circular(
                                            8,
                                          ),
                                        ),
                                        child: const Icon(
                                          Icons.inventory_2_outlined,
                                          size: 16,
                                          color: _T.brand,
                                        ),
                                      ),
                                      const SizedBox(width: 10),
                                      Expanded(
                                        child: Text(
                                          '${o['product_name']}',
                                          style: const TextStyle(
                                            fontSize: 13,
                                            fontWeight: FontWeight.w500,
                                            color: _T.text,
                                          ),
                                          maxLines: 1,
                                          overflow: TextOverflow.ellipsis,
                                        ),
                                      ),
                                    ],
                                  ),
                                ),

                              if (o['driver_name'] != null) ...[
                                const SizedBox(height: 8),
                                Row(
                                  children: [
                                    const Icon(
                                      Icons.person_outline,
                                      size: 14,
                                      color: _T.brand,
                                    ),
                                    const SizedBox(width: 6),
                                    Text(
                                      'Driver: ${o['driver_name']}',
                                      style: const TextStyle(
                                        fontSize: 13,
                                        fontWeight: FontWeight.w600,
                                        color: _T.text,
                                      ),
                                    ),
                                  ],
                                ),
                              ],

                              if ((o['rejection_reason'] ?? '')
                                  .toString()
                                  .trim()
                                  .isNotEmpty) ...[
                                const SizedBox(height: 8),
                                Container(
                                  padding: const EdgeInsets.symmetric(
                                    horizontal: 10,
                                    vertical: 8,
                                  ),
                                  decoration: BoxDecoration(
                                    color: _T.error.withOpacity(0.06),
                                    borderRadius: BorderRadius.circular(10),
                                    border: Border.all(
                                      color: _T.error.withOpacity(0.25),
                                    ),
                                  ),
                                  child: Row(
                                    crossAxisAlignment:
                                        CrossAxisAlignment.start,
                                    children: [
                                      const Icon(
                                        Icons.info_outline_rounded,
                                        size: 15,
                                        color: _T.error,
                                      ),
                                      const SizedBox(width: 8),
                                      Expanded(
                                        child: Text(
                                          'Rejection reason: ${o['rejection_reason']}',
                                          style: const TextStyle(
                                            fontSize: 12,
                                            color: _T.error,
                                            height: 1.35,
                                          ),
                                        ),
                                      ),
                                    ],
                                  ),
                                ),
                              ],

                              const SizedBox(height: 8),
                              Row(
                                children: [
                                  const Icon(
                                    Icons.account_balance_wallet_outlined,
                                    size: 14,
                                    color: _T.muted,
                                  ),
                                  const SizedBox(width: 6),
                                  const Text(
                                    'Payment: Cash on Hand',
                                    style: TextStyle(
                                      fontSize: 12,
                                      color: _T.muted,
                                    ),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 12),
                              Row(
                                children: [
                                  const Icon(
                                    Icons.payments_outlined,
                                    size: 14,
                                    color: _T.muted,
                                  ),
                                  const SizedBox(width: 6),
                                  const Text(
                                    'Total',
                                    style: TextStyle(
                                      fontSize: 12,
                                      color: _T.muted,
                                    ),
                                  ),
                                  const SizedBox(width: 6),
                                  Text(
                                    '₱${o['total_amount'] ?? '0'}',
                                    style: const TextStyle(
                                      fontSize: 15,
                                      fontWeight: FontWeight.w800,
                                      color: _T.brand,
                                    ),
                                  ),
                                  const Spacer(),
                                  if (onCancel != null) ...[
                                    InkWell(
                                      onTap: onCancel,
                                      borderRadius: BorderRadius.circular(20),
                                      child: Container(
                                        padding: const EdgeInsets.symmetric(
                                          horizontal: 10,
                                          vertical: 6,
                                        ),
                                        decoration: BoxDecoration(
                                          color: _T.error.withOpacity(0.08),
                                          borderRadius: BorderRadius.circular(
                                            20,
                                          ),
                                        ),
                                        child: Row(
                                          children: const [
                                            Icon(
                                              Icons.cancel_outlined,
                                              size: 14,
                                              color: _T.error,
                                            ),
                                            SizedBox(width: 4),
                                            Text(
                                              'Cancel',
                                              style: TextStyle(
                                                fontSize: 12,
                                                fontWeight: FontWeight.w700,
                                                color: _T.error,
                                              ),
                                            ),
                                          ],
                                        ),
                                      ),
                                    ),
                                    const SizedBox(width: 8),
                                  ],
                                  if (onReceipt != null) ...[
                                    InkWell(
                                      onTap: onReceipt,
                                      borderRadius: BorderRadius.circular(20),
                                      child: Container(
                                        padding: const EdgeInsets.symmetric(
                                          horizontal: 10,
                                          vertical: 6,
                                        ),
                                        decoration: BoxDecoration(
                                          color: _T.success.withOpacity(0.08),
                                          borderRadius: BorderRadius.circular(
                                            20,
                                          ),
                                        ),
                                        child: Row(
                                          children: const [
                                            Icon(
                                              Icons.receipt_long_outlined,
                                              size: 14,
                                              color: _T.success,
                                            ),
                                            SizedBox(width: 4),
                                            Text(
                                              'Receipt',
                                              style: TextStyle(
                                                fontSize: 12,
                                                fontWeight: FontWeight.w700,
                                                color: _T.success,
                                              ),
                                            ),
                                          ],
                                        ),
                                      ),
                                    ),
                                    const SizedBox(width: 8),
                                  ],
                                  InkWell(
                                    onTap: onTrack,
                                    borderRadius: BorderRadius.circular(20),
                                    child: Container(
                                      padding: const EdgeInsets.symmetric(
                                        horizontal: 10,
                                        vertical: 6,
                                      ),
                                      decoration: BoxDecoration(
                                        color: _T.brand.withOpacity(0.08),
                                        borderRadius: BorderRadius.circular(20),
                                      ),
                                      child: Row(
                                        children: const [
                                          Icon(
                                            Icons.route_outlined,
                                            size: 14,
                                            color: _T.brand,
                                          ),
                                          SizedBox(width: 4),
                                          Text(
                                            'Track',
                                            style: TextStyle(
                                              fontSize: 12,
                                              fontWeight: FontWeight.w700,
                                              color: _T.brand,
                                            ),
                                          ),
                                          Icon(
                                            Icons.chevron_right_rounded,
                                            size: 16,
                                            color: _T.brand,
                                          ),
                                        ],
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                            ],
                          ),
                        ),
                        crossFadeState: isExpanded
                            ? CrossFadeState.showSecond
                            : CrossFadeState.showFirst,
                        duration: const Duration(milliseconds: 250),
                        sizeCurve: Curves.easeInOut,
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

// ============================================================
// Tracking bottom sheet
// ============================================================
class _TrackingSheet extends StatelessWidget {
  final dynamic order;
  final VoidCallback onRefresh;

  const _TrackingSheet({required this.order, required this.onRefresh});

  static const List<_Stage> _stages = [
    _Stage(
      key: 'pending',
      label: 'Order placed',
      description: 'We received your order.',
      icon: Icons.receipt_long_outlined,
    ),
    _Stage(
      key: 'confirmed',
      label: 'Confirmed',
      description: 'Your order has been confirmed.',
      icon: Icons.verified_outlined,
    ),
    _Stage(
      key: 'in_transit',
      label: 'In transit',
      description: 'Your order is on the way.',
      icon: Icons.local_shipping_outlined,
    ),
    _Stage(
      key: 'delivered',
      label: 'Delivered',
      description: 'Your order has arrived.',
      icon: Icons.check_circle_outline_rounded,
    ),
  ];

  int _stageIndexFor(String? status) {
    switch (status) {
      case 'pending':
        return 0;
      case 'approved':
      case 'confirmed':
        return 1;
      case 'picked_up':
      case 'in_transit':
        return 2;
      case 'delivered':
        return 3;
      case 'cancelled':
      case 'rejected':
        return -1;
      default:
        return 0;
    }
  }

  @override
  Widget build(BuildContext context) {
    final status = order['order_status'] ?? 'pending';
    final isCancelled = status == 'cancelled' || status == 'rejected';
    final currentIndex = _stageIndexFor(status);
    final progress = isCancelled ? 0.0 : (currentIndex + 1) / _stages.length;

    return DraggableScrollableSheet(
      initialChildSize: 0.75,
      minChildSize: 0.5,
      maxChildSize: 0.95,
      expand: false,
      builder: (_, scrollController) {
        return SingleChildScrollView(
          controller: scrollController,
          padding: EdgeInsets.only(
            bottom: MediaQuery.of(context).padding.bottom + 24,
          ),
          child: Padding(
            padding: const EdgeInsets.fromLTRB(24, 12, 24, 0),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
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
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'Order #${order['order_id']}',
                            style: const TextStyle(
                              fontSize: 20,
                              fontWeight: FontWeight.w800,
                              letterSpacing: -0.5,
                              color: _T.text,
                            ),
                          ),
                          if (order['order_date'] != null)
                            Padding(
                              padding: const EdgeInsets.only(top: 2),
                              child: Text(
                                '${order['order_date']}',
                                style: const TextStyle(
                                  fontSize: 12,
                                  color: _T.muted,
                                ),
                              ),
                            ),
                        ],
                      ),
                    ),
                    _statusChip(status),
                  ],
                ),
                const SizedBox(height: 20),
                _banner(status, isCancelled),
                const SizedBox(height: 16),

                if (order['proof_url'] != null &&
                    order['proof_url'].toString().isNotEmpty) ...[
                  _proofCard(order),
                  const SizedBox(height: 16),
                ],

                if (status == 'in_transit' || status == 'delivered') ...[
                  SizedBox(
                    height: 48,
                    width: double.infinity,
                    child: OutlinedButton.icon(
                      icon: const Icon(Icons.map_outlined, size: 18),
                      label: Text(
                        status == 'in_transit'
                            ? 'Track on live map'
                            : 'View delivery route',
                      ),
                      style: OutlinedButton.styleFrom(
                        foregroundColor: _T.brand,
                        side: BorderSide(color: _T.brand.withOpacity(0.4)),
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(14),
                        ),
                        textStyle: const TextStyle(
                          fontSize: 14,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                      onPressed: () {
                        Navigator.push(
                          context,
                          MaterialPageRoute(
                            builder: (_) => OrderTrackingMapScreen(
                              orderId:
                                  int.tryParse(order['order_id'].toString()) ??
                                  0,
                              orderStatus: status,
                              productName: order['product_name']?.toString(),
                              courierName: order['driver_name']?.toString(),
                              productQuantity: order['quantity'] != null
                                  ? int.tryParse(order['quantity'].toString())
                                  : 1,
                            ),
                          ),
                        );
                      },
                    ),
                  ),
                  const SizedBox(height: 16),
                ],

                if (status == 'pending' || status == 'approved') ...[
                  SizedBox(
                    height: 48,
                    width: double.infinity,
                    child: TextButton.icon(
                      icon: const Icon(Icons.cancel_outlined, size: 18),
                      label: const Text('Cancel Order'),
                      style: TextButton.styleFrom(
                        foregroundColor: _T.error,
                        side: BorderSide(color: _T.error.withOpacity(0.4)),
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(14),
                        ),
                        textStyle: const TextStyle(
                          fontSize: 14,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                      onPressed: () async {
                        final confirm = await showDialog<bool>(
                          context: context,
                          builder: (ctx) => AlertDialog(
                            shape: RoundedRectangleBorder(
                              borderRadius: BorderRadius.circular(20),
                            ),
                            title: const Text('Cancel Order?'),
                            content: const Text(
                              'Are you sure you want to cancel this order?',
                            ),
                            actions: [
                              TextButton(
                                onPressed: () => Navigator.pop(ctx, false),
                                child: const Text(
                                  'No',
                                  style: TextStyle(color: _T.text),
                                ),
                              ),
                              TextButton(
                                onPressed: () => Navigator.pop(ctx, true),
                                child: const Text(
                                  'Yes, Cancel',
                                  style: TextStyle(color: _T.error),
                                ),
                              ),
                            ],
                          ),
                        );

                        if (confirm == true) {
                          final res = await ApiService.cancelOrder(
                            int.tryParse(order['order_id'].toString()) ?? 0,
                          );
                          if (context.mounted) {
                            Navigator.pop(context);
                            if (res['success'] == true) {
                              ScaffoldMessenger.of(context).showSnackBar(
                                const SnackBar(
                                  content: Text('Order cancelled successfully'),
                                  backgroundColor: _T.success,
                                ),
                              );
                              onRefresh();
                            } else {
                              ScaffoldMessenger.of(context).showSnackBar(
                                SnackBar(
                                  content: Text(
                                    res['message'] ?? 'Failed to cancel',
                                  ),
                                  backgroundColor: _T.error,
                                ),
                              );
                            }
                          }
                        }
                      },
                    ),
                  ),
                  const SizedBox(height: 16),
                ],

                if (!isCancelled) ...[
                  ClipRRect(
                    borderRadius: BorderRadius.circular(4),
                    child: LinearProgressIndicator(
                      value: progress,
                      minHeight: 6,
                      backgroundColor: _T.border,
                      valueColor: const AlwaysStoppedAnimation<Color>(_T.brand),
                    ),
                  ),
                  const SizedBox(height: 8),
                  Text(
                    'Step ${currentIndex + 1} of ${_stages.length}',
                    style: const TextStyle(fontSize: 11, color: _T.muted),
                  ),
                  const SizedBox(height: 20),
                  ..._buildTimeline(currentIndex),
                ],
                const SizedBox(height: 24),
                Container(
                  padding: const EdgeInsets.all(16),
                  decoration: BoxDecoration(
                    color: _T.bg,
                    borderRadius: BorderRadius.circular(14),
                    border: Border.all(color: _T.border),
                  ),
                  child: Column(
                    children: [
                      if (order['product_name'] != null)
                        _detailRow(
                          icon: Icons.inventory_2_outlined,
                          label: 'Product',
                          value: '${order['product_name']}',
                        ),
                      if (order['driver_name'] != null) ...[
                        const SizedBox(height: 10),
                        _detailRow(
                          icon: Icons.local_shipping_outlined,
                          label: 'Driver',
                          value: '${order['driver_name']}',
                        ),
                      ],
                      const SizedBox(height: 10),
                      _detailRow(
                        icon: Icons.payments_outlined,
                        label: 'Total',
                        value: '₱${order['total_amount'] ?? '0'}',
                        valueColor: _T.brand,
                        valueBold: true,
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        );
      },
    );
  }

  Widget _proofCard(dynamic order) {
    final uploadedAt = order['proof_uploaded_at']?.toString();
    final driverName = order['driver_name']?.toString();

    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: _T.success.withOpacity(0.06),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: _T.success.withOpacity(0.3)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(Icons.verified_outlined, size: 18, color: _T.success),
              const SizedBox(width: 8),
              const Expanded(
                child: Text(
                  'Proof of delivery',
                  style: TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w700,
                    color: _T.success,
                  ),
                ),
              ),
              Text(
                driverName == null ? 'Photo' : 'by $driverName',
                style: const TextStyle(fontSize: 11, color: _T.muted),
              ),
            ],
          ),
          const SizedBox(height: 10),
          ClipRRect(
            borderRadius: BorderRadius.circular(10),
            child: Image.network(
              order['proof_url'].toString(),
              headers: ApiService.mediaHeaders,
              width: double.infinity,
              height: 200,
              fit: BoxFit.cover,
              loadingBuilder: (context, child, progress) {
                if (progress == null) return child;
                return Container(
                  height: 200,
                  alignment: Alignment.center,
                  color: _T.bg,
                  child: const CircularProgressIndicator(color: _T.brand),
                );
              },
              errorBuilder: (context, error, stackTrace) => Container(
                height: 200,
                alignment: Alignment.center,
                color: _T.bg,
                child: const Text(
                  'Proof photo could not be loaded',
                  style: TextStyle(fontSize: 12, color: _T.muted),
                ),
              ),
            ),
          ),
          if (uploadedAt != null && uploadedAt.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(
              'Uploaded $uploadedAt',
              style: const TextStyle(fontSize: 11, color: _T.muted),
            ),
          ],
        ],
      ),
    );
  }

  Widget _statusChip(String status) {
    final color = _colorFor(status);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(
        color: color.withOpacity(0.10),
        borderRadius: BorderRadius.circular(20),
      ),
      child: Text(
        _labelFor(status),
        style: TextStyle(
          color: color,
          fontSize: 11,
          fontWeight: FontWeight.w700,
        ),
      ),
    );
  }

  Widget _banner(String status, bool isCancelled) {
    final color = isCancelled ? _T.error : _colorFor(status);
    final icon = isCancelled ? Icons.cancel_outlined : _iconFor(status);
    final rejectionReason =
        (order['rejection_reason'] ?? '').toString().trim();
    final message = isCancelled
        ? (rejectionReason.isNotEmpty
            ? 'This order was rejected: $rejectionReason'
            : 'This order was cancelled.')
        : _bannerMessageFor(status);

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      decoration: BoxDecoration(
        color: color.withOpacity(0.06),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: color.withOpacity(0.25)),
      ),
      child: Row(
        children: [
          Icon(icon, size: 20, color: color),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              message,
              style: TextStyle(
                fontSize: 13,
                color: color,
                fontWeight: FontWeight.w600,
                height: 1.3,
              ),
            ),
          ),
        ],
      ),
    );
  }

  List<Widget> _buildTimeline(int currentIndex) {
    final widgets = <Widget>[];
    for (var i = 0; i < _stages.length; i++) {
      widgets.add(
        _timelineRow(
          stage: _stages[i],
          done: i < currentIndex,
          active: i == currentIndex,
          isLast: i == _stages.length - 1,
        ),
      );
    }
    return widgets;
  }

  Widget _timelineRow({
    required _Stage stage,
    required bool done,
    required bool active,
    required bool isLast,
  }) {
    final color = done || active ? _T.brand : _T.muted;
    return IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SizedBox(
            width: 32,
            child: Column(
              children: [
                Container(
                  height: 24,
                  width: 24,
                  decoration: BoxDecoration(
                    color: done
                        ? _T.brand
                        : active
                        ? _T.brand.withOpacity(0.15)
                        : _T.border,
                    shape: BoxShape.circle,
                    border: Border.all(
                      color: active ? _T.brand : Colors.transparent,
                      width: 2,
                    ),
                  ),
                  child: Icon(
                    done ? Icons.check_rounded : stage.icon,
                    size: 12,
                    color: done
                        ? Colors.white
                        : active
                        ? _T.brand
                        : _T.muted,
                  ),
                ),
                if (!isLast)
                  Expanded(
                    child: Container(
                      width: 2,
                      color: done ? _T.brand : _T.border,
                    ),
                  ),
              ],
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Padding(
              padding: EdgeInsets.only(bottom: isLast ? 0 : 24),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    stage.label,
                    style: TextStyle(
                      fontSize: 14,
                      fontWeight: FontWeight.w600,
                      color: color,
                    ),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    stage.description,
                    style: const TextStyle(
                      fontSize: 12,
                      color: _T.muted,
                      height: 1.4,
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _detailRow({
    required IconData icon,
    required String label,
    required String value,
    Color? valueColor,
    bool valueBold = false,
  }) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.only(top: 2.0),
          child: Icon(icon, size: 15, color: _T.muted),
        ),
        const SizedBox(width: 10),
        Text(label, style: const TextStyle(fontSize: 13, color: _T.muted)),
        const SizedBox(width: 16),
        Expanded(
          child: Text(
            value,
            textAlign: TextAlign.right,
            style: TextStyle(
              fontSize: 13,
              fontWeight: valueBold ? FontWeight.w700 : FontWeight.w500,
              color: valueColor ?? _T.text,
            ),
          ),
        ),
      ],
    );
  }

  Color _colorFor(String s) {
    switch (s) {
      case 'pending':
        return _T.warning;
      case 'approved':
      case 'confirmed':
        return _T.purple;
      case 'picked_up':
      case 'in_transit':
        return _T.info;
      case 'delivered':
        return _T.success;
      case 'cancelled':
      case 'rejected':
        return _T.error;
      default:
        return _T.muted;
    }
  }

  IconData _iconFor(String s) {
    switch (s) {
      case 'pending':
        return Icons.schedule_rounded;
      case 'confirmed':
        return Icons.verified_outlined;
      case 'in_transit':
        return Icons.local_shipping_outlined;
      case 'delivered':
        return Icons.check_circle_outline_rounded;
      default:
        return Icons.receipt_long_outlined;
    }
  }

  String _labelFor(String s) {
    switch (s) {
      case 'in_transit':
        return 'In transit';
      case 'pending':
        return 'Pending';
      case 'confirmed':
      case 'approved':
        return 'Confirmed';
      case 'delivered':
        return 'Delivered';
      case 'rejected':
        return 'Rejected';
      case 'cancelled':
        return 'Cancelled';
      default:
        return s;
    }
  }

  String _bannerMessageFor(String s) {
    switch (s) {
      case 'pending':
        return 'Your order is being prepared.';
      case 'confirmed':
      case 'approved':
        return 'Your order has been confirmed and is being packed.';
      case 'in_transit':
        return 'Your order is on its way to you.';
      case 'delivered':
        return 'Your order has been delivered. Enjoy!';
      default:
        return 'Tracking your order.';
    }
  }
}

class _Stage {
  final String key;
  final String label;
  final String description;
  final IconData icon;
  const _Stage({
    required this.key,
    required this.label,
    required this.description,
    required this.icon,
  });
}

// ============================================================
// Approved-order receipt
// ============================================================
class _ReceiptSheet extends StatefulWidget {
  final dynamic order;
  final int retailerId;
  final String? retailerName;

  const _ReceiptSheet({
    required this.order,
    required this.retailerId,
    this.retailerName,
  });

  @override
  State<_ReceiptSheet> createState() => _ReceiptSheetState();
}

class _ReceiptSheetState extends State<_ReceiptSheet> {
  List<dynamic> _sensorReadings = [];
  bool _loadingSensors = true;

  dynamic get order => widget.order;
  String? get retailerName => widget.retailerName;

  @override
  void initState() {
    super.initState();
    _loadSensorHistory();
  }

  Future<void> _loadSensorHistory() async {
    final orderId = int.tryParse(order['order_id']?.toString() ?? '') ?? 0;
    final readings = await ApiService.getOrderSensorHistory(
      orderId,
      widget.retailerId,
    );
    if (!mounted) return;
    setState(() {
      _sensorReadings = readings;
      _loadingSensors = false;
    });
  }

  String _money(dynamic value) {
    final amount = double.tryParse(value?.toString() ?? '') ?? 0;
    return '₱${amount.toStringAsFixed(2)}';
  }

  String _statusLabel(dynamic status) {
    switch (status) {
      case 'approved':
      case 'waiting_for_pickup':
        return 'APPROVED';
      case 'in_transit':
        return 'IN TRANSIT';
      case 'delivered':
        return 'DELIVERED';
      default:
        return (status?.toString() ?? '').toUpperCase();
    }
  }

  @override
  Widget build(BuildContext context) {
    final items = (order['items'] as List?) ?? const [];
    final orderId = order['order_id']?.toString() ?? '-';
    final status = order['order_status']?.toString() ?? '';
    final date = order['order_date']?.toString() ?? '';

    return Container(
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
      ),
      padding: const EdgeInsets.fromLTRB(24, 12, 24, 24),
      child: SafeArea(
        top: false,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Center(
                child: Container(
                  width: 44,
                  height: 5,
                  decoration: BoxDecoration(
                    color: _T.border,
                    borderRadius: BorderRadius.circular(4),
                  ),
                ),
              ),
              const SizedBox(height: 18),
              Row(
                children: [
                  Container(
                    height: 44,
                    width: 44,
                    decoration: BoxDecoration(
                      color: _T.brand,
                      borderRadius: BorderRadius.circular(12),
                    ),
                    alignment: Alignment.center,
                    child: const Icon(
                      Icons.receipt_long_rounded,
                      color: Colors.white,
                      size: 22,
                    ),
                  ),
                  const SizedBox(width: 12),
                  const Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'KimFresh',
                          style: TextStyle(
                            fontSize: 18,
                            fontWeight: FontWeight.w900,
                            color: _T.text,
                          ),
                        ),
                        Text(
                          'Official order receipt',
                          style: TextStyle(fontSize: 12, color: _T.muted),
                        ),
                      ],
                    ),
                  ),
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 10,
                      vertical: 6,
                    ),
                    decoration: BoxDecoration(
                      color: _T.success.withOpacity(0.10),
                      borderRadius: BorderRadius.circular(20),
                    ),
                    child: Text(
                      _statusLabel(status),
                      style: const TextStyle(
                        fontSize: 10,
                        fontWeight: FontWeight.w800,
                        letterSpacing: 0.5,
                        color: _T.success,
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 20),
              Container(height: 1, color: _T.border),
              const SizedBox(height: 16),
              _row('Receipt no.', '#$orderId'),
              _row('Date', date),
              if (retailerName != null && retailerName!.isNotEmpty)
                _row('Store', retailerName!),
              _row('Payment method', 'Cash on Hand'),
              const SizedBox(height: 16),
              Container(height: 1, color: _T.border),
              const SizedBox(height: 12),
              const Row(
                children: [
                  Expanded(
                    flex: 3,
                    child: Text(
                      'Item',
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w800,
                        color: _T.muted,
                      ),
                    ),
                  ),
                  Expanded(
                    child: Text(
                      'Qty',
                      textAlign: TextAlign.center,
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w800,
                        color: _T.muted,
                      ),
                    ),
                  ),
                  Expanded(
                    flex: 2,
                    child: Text(
                      'Amount',
                      textAlign: TextAlign.right,
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w800,
                        color: _T.muted,
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              if (items.isEmpty)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 8),
                  child: Text(
                    order['product_name']?.toString() ?? 'Order items',
                    style: const TextStyle(fontSize: 13, color: _T.text),
                  ),
                )
              else
                ...items.map((item) {
                  final qty = item['quantity'] ?? 0;
                  final unit = item['unit_price'];
                  final subtotal =
                      item['subtotal'] ??
                      ((double.tryParse(unit?.toString() ?? '') ?? 0) *
                          (int.tryParse(qty.toString()) ?? 0));
                  return Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Expanded(
                          flex: 3,
                          child: Text(
                            item['product_name']?.toString() ?? 'Item',
                            style: const TextStyle(
                              fontSize: 13,
                              fontWeight: FontWeight.w500,
                              color: _T.text,
                            ),
                          ),
                        ),
                        Expanded(
                          child: Text(
                            '$qty',
                            textAlign: TextAlign.center,
                            style: const TextStyle(
                              fontSize: 13,
                              color: _T.text,
                            ),
                          ),
                        ),
                        Expanded(
                          flex: 2,
                          child: Text(
                            _money(subtotal),
                            textAlign: TextAlign.right,
                            style: const TextStyle(
                              fontSize: 13,
                              color: _T.text,
                            ),
                          ),
                        ),
                      ],
                    ),
                  );
                }),
              const SizedBox(height: 10),
              Container(height: 1, color: _T.border),
              const SizedBox(height: 12),
              Row(
                children: [
                  const Text(
                    'Total',
                    style: TextStyle(
                      fontSize: 15,
                      fontWeight: FontWeight.w800,
                      color: _T.text,
                    ),
                  ),
                  const Spacer(),
                  Text(
                    _money(order['total_amount']),
                    style: const TextStyle(
                      fontSize: 20,
                      fontWeight: FontWeight.w900,
                      color: _T.brand,
                      letterSpacing: -0.5,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 16),
              _coldChainCard(),
              const SizedBox(height: 12),
              Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: _T.success.withOpacity(0.06),
                  borderRadius: BorderRadius.circular(10),
                  border: Border.all(color: _T.success.withOpacity(0.25)),
                ),
                child: const Row(
                  children: [
                    Icon(Icons.verified_outlined, size: 18, color: _T.success),
                    SizedBox(width: 8),
                    Expanded(
                      child: Text(
                        'Approved by admin. Please prepare the exact amount in cash upon delivery.',
                        style: TextStyle(
                          fontSize: 12,
                          color: _T.success,
                          height: 1.35,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 18),
              SizedBox(
                height: 48,
                child: ElevatedButton(
                  onPressed: () => Navigator.pop(context),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: _T.brand,
                    foregroundColor: Colors.white,
                    elevation: 0,
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(14),
                    ),
                  ),
                  child: const Text(
                    'Close receipt',
                    style: TextStyle(fontWeight: FontWeight.w700),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _coldChainCard() {
    final temps = _sensorReadings
        .map((r) => _asDouble(r['temperature']))
        .whereType<double>()
        .toList();
    final hums = _sensorReadings
        .map((r) => _asDouble(r['humidity']))
        .whereType<double>()
        .toList();
    final alerts = _sensorReadings.where(_isAlert).length;
    final avgTemp = temps.isEmpty
        ? null
        : temps.reduce((a, b) => a + b) / temps.length;
    final maxTemp = temps.isEmpty
        ? null
        : temps.reduce((a, b) => a > b ? a : b);
    final avgHum = hums.isEmpty
        ? null
        : hums.reduce((a, b) => a + b) / hums.length;
    final recent = _sensorReadings.reversed.take(4).toList();

    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: _T.info.withValues(alpha: 0.05),
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: _T.info.withValues(alpha: 0.22)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Container(
                width: 34,
                height: 34,
                decoration: BoxDecoration(
                  color: _T.info.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(9),
                ),
                child: const Icon(
                  Icons.ac_unit_rounded,
                  size: 18,
                  color: _T.info,
                ),
              ),
              const SizedBox(width: 10),
              const Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Cold-chain history',
                      style: TextStyle(
                        fontSize: 13,
                        fontWeight: FontWeight.w800,
                        color: _T.text,
                      ),
                    ),
                    Text(
                      'Temperature and humidity recorded during delivery',
                      style: TextStyle(fontSize: 11, color: _T.muted),
                    ),
                  ],
                ),
              ),
              if (_sensorReadings.isNotEmpty)
                Text(
                  '${_sensorReadings.length}',
                  style: const TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w800,
                    color: _T.info,
                  ),
                ),
            ],
          ),
          const SizedBox(height: 12),
          if (_loadingSensors)
            const Center(
              child: Padding(
                padding: EdgeInsets.symmetric(vertical: 8),
                child: SizedBox(
                  width: 20,
                  height: 20,
                  child: CircularProgressIndicator(
                    strokeWidth: 2,
                    color: _T.info,
                  ),
                ),
              ),
            )
          else if (_sensorReadings.isEmpty)
            const Text(
              'No temperature or humidity readings were recorded for this order.',
              style: TextStyle(fontSize: 12, color: _T.muted, height: 1.35),
            )
          else ...[
            Row(
              children: [
                Expanded(
                  child: _metric(
                    'Avg temp',
                    avgTemp == null ? '-' : '${avgTemp.toStringAsFixed(1)} °C',
                    _T.info,
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: _metric(
                    'Peak',
                    maxTemp == null ? '-' : '${maxTemp.toStringAsFixed(1)} °C',
                    maxTemp != null && maxTemp >= 10 ? _T.warning : _T.success,
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: _metric(
                    'Avg humidity',
                    avgHum == null ? '-' : '${avgHum.toStringAsFixed(1)} %',
                    _T.brand,
                  ),
                ),
              ],
            ),
            if (alerts > 0) ...[
              const SizedBox(height: 8),
              Text(
                '$alerts alert${alerts == 1 ? '' : 's'} recorded',
                style: const TextStyle(
                  fontSize: 11,
                  fontWeight: FontWeight.w700,
                  color: _T.error,
                ),
              ),
            ],
            const SizedBox(height: 10),
            ...recent.map(_sensorRow),
            if (_sensorReadings.length > recent.length)
              TextButton(
                onPressed: _showAllReadings,
                style: TextButton.styleFrom(
                  foregroundColor: _T.info,
                  padding: EdgeInsets.zero,
                  alignment: Alignment.centerLeft,
                ),
                child: Text('View all ${_sensorReadings.length} readings'),
              ),
          ],
        ],
      ),
    );
  }

  Widget _metric(String label, String value, Color color) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 8),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(9),
        border: Border.all(color: _T.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            style: const TextStyle(
              fontSize: 9,
              color: _T.muted,
              fontWeight: FontWeight.w600,
            ),
          ),
          const SizedBox(height: 2),
          Text(
            value,
            style: TextStyle(
              fontSize: 12,
              color: color,
              fontWeight: FontWeight.w800,
            ),
          ),
        ],
      ),
    );
  }

  Widget _sensorRow(dynamic reading) {
    final temp = _asDouble(reading['temperature']);
    final hum = _asDouble(reading['humidity']);
    final alert = _isAlert(reading);
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 5),
      child: Row(
        children: [
          Icon(
            alert ? Icons.warning_amber_rounded : Icons.thermostat_rounded,
            size: 16,
            color: alert ? _T.error : _T.success,
          ),
          const SizedBox(width: 7),
          Expanded(
            child: Text(
              _formatReadingTime(reading['reading_timestamp']),
              style: const TextStyle(fontSize: 11, color: _T.muted),
            ),
          ),
          Text(
            temp == null ? '-' : '${temp.toStringAsFixed(1)} °C',
            style: TextStyle(
              fontSize: 12,
              fontWeight: FontWeight.w700,
              color: alert ? _T.error : _T.text,
            ),
          ),
          const SizedBox(width: 10),
          SizedBox(
            width: 48,
            child: Text(
              hum == null ? '-' : '${hum.toStringAsFixed(1)} %',
              textAlign: TextAlign.right,
              style: const TextStyle(fontSize: 11, color: _T.muted),
            ),
          ),
        ],
      ),
    );
  }

  void _showAllReadings() {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => OrderSensorLogSheet(
        readings: _sensorReadings,
        orderId: order['order_id']?.toString() ?? '',
      ),
    );
  }

  double? _asDouble(dynamic value) {
    if (value == null) return null;
    if (value is num) return value.toDouble();
    return double.tryParse(value.toString());
  }

  bool _isAlert(dynamic reading) {
    final value = reading['is_alert'];
    return value == true || value == 1 || value == '1';
  }

  String _formatReadingTime(dynamic value) {
    final dt = DateTime.tryParse(value?.toString() ?? '')?.toLocal();
    if (dt == null) return value?.toString() ?? '';
    const months = [
      'Jan',
      'Feb',
      'Mar',
      'Apr',
      'May',
      'Jun',
      'Jul',
      'Aug',
      'Sep',
      'Oct',
      'Nov',
      'Dec',
    ];
    final hour = dt.hour % 12 == 0 ? 12 : dt.hour % 12;
    final minute = dt.minute.toString().padLeft(2, '0');
    final period = dt.hour >= 12 ? 'PM' : 'AM';
    return '${months[dt.month - 1]} ${dt.day}, $hour:$minute $period';
  }

  Widget _row(String label, String value) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 3),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 110,
            child: Text(
              label,
              style: const TextStyle(fontSize: 12, color: _T.muted),
            ),
          ),
          Expanded(
            child: Text(
              value,
              style: const TextStyle(
                fontSize: 12,
                fontWeight: FontWeight.w600,
                color: _T.text,
              ),
            ),
          ),
        ],
      ),
    );
  }
}
