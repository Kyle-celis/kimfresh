import 'package:flutter/material.dart';
import '../services/api.dart';
import '../theme/app_theme.dart';

class DeliveryHistoryScreen extends StatefulWidget {
  final int driverId;
  DeliveryHistoryScreen({required this.driverId});

  @override
  _DeliveryHistoryScreenState createState() => _DeliveryHistoryScreenState();
}

class _DeliveryHistoryScreenState extends State<DeliveryHistoryScreen> {
  List<dynamic> history = [];
  bool loading = true;

  String? _expandedOrderId;
  String _rangeFilter = 'all'; // 'all' | 'today' | 'week'

  @override
  void initState() {
    super.initState();
    loadHistory();
  }

  Future<void> loadHistory() async {
    setState(() => loading = true);

    final allDeliveries = await ApiService.getDeliveries(widget.driverId);

    final delivered = allDeliveries.where((d) {
      if (d is Map) {
        return d['delivery_status'] == 'delivered';
      }
      return false;
    }).toList();

    if (!mounted) return;
    setState(() {
      history = delivered;
      loading = false;
    });
  }

  bool _inRange(dynamic d) {
    if (_rangeFilter == 'all') return true;
    final raw = d is Map ? (d['delivery_date'] ?? d['order_date']) : null;
    final dt = DateTime.tryParse(raw?.toString() ?? '');
    if (dt == null) return false;
    final local = dt.toLocal();
    final now = DateTime.now();
    if (_rangeFilter == 'today') {
      return local.year == now.year &&
          local.month == now.month &&
          local.day == now.day;
    }
    final monday = DateTime(now.year, now.month, now.day)
        .subtract(Duration(days: now.weekday - 1));
    return !local.isBefore(monday);
  }

  Widget _rangeChip(String label, String value) {
    final selected = _rangeFilter == value;
    return GestureDetector(
      onTap: () => setState(() => _rangeFilter = value),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 9),
        decoration: BoxDecoration(
          color: selected ? AppColors.burgundy : AppColors.surface,
          borderRadius: BorderRadius.circular(20),
          border: Border.all(
            color: selected ? AppColors.burgundy : AppColors.border,
          ),
        ),
        child: Text(
          label,
          style: TextStyle(
            fontSize: 12,
            fontWeight: FontWeight.w700,
            color: selected ? Colors.white : AppColors.textPrimary,
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    Widget body;
    if (loading) {
      body = const Center(
          child: CircularProgressIndicator(color: AppColors.burgundy));
    } else if (history.isEmpty) {
      body = Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 100,
              height: 100,
              decoration: BoxDecoration(
                color: AppColors.burgundy.withOpacity(0.05),
                shape: BoxShape.circle,
              ),
              alignment: Alignment.center,
              child: const Icon(Icons.history_rounded,
                  size: 48, color: AppColors.burgundy),
            ),
            const SizedBox(height: 24),
            const Text(
              'No delivery history yet',
              style: TextStyle(
                fontSize: 18,
                fontWeight: FontWeight.w700,
                color: AppColors.textPrimary,
              ),
            ),
            const SizedBox(height: 8),
            const Text(
              'Completed deliveries will appear here.',
              style: TextStyle(fontSize: 14, color: AppColors.textSecondary),
            ),
          ],
        ),
      );
    } else {
      final filtered = history.where(_inRange).toList();
      body = Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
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
          Expanded(
            child: filtered.isEmpty
                ? const Center(
                    child: Text(
                      'No deliveries in this period.',
                      style: TextStyle(
                        fontSize: 14,
                        color: AppColors.textSecondary,
                      ),
                    ),
                  )
                : ListView.builder(
                    padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
                    itemCount: filtered.length,
                    physics: const AlwaysScrollableScrollPhysics(),
                    itemBuilder: (context, i) {
                      final d = filtered[i];
                      final orderId = d['order_id']?.toString() ?? '-';
                      final isExpanded = _expandedOrderId == orderId;

                      return _HistoryCard(
                        data: d,
                        isExpanded: isExpanded,
                        onTap: () {
                          setState(() {
                            _expandedOrderId = isExpanded ? null : orderId;
                          });
                        },
                      );
                    },
                  ),
          ),
        ],
      );
    }

    return Scaffold(
      backgroundColor: AppColors.canvas,
      appBar: AppBar(
        titleSpacing: 16,
        centerTitle: false,
        backgroundColor: Colors.white,
        elevation: 0,
        surfaceTintColor: Colors.transparent,
        iconTheme: const IconThemeData(color: AppColors.textPrimary),
        title: const Text(
          'Delivery History',
          style: TextStyle(
            color: AppColors.textPrimary,
            fontWeight: FontWeight.w900,
            fontSize: 24,
          ),
        ),
      ),
      body: RefreshIndicator(
        color: AppColors.burgundy,
        onRefresh: loadHistory,
        child: body,
      ),
    );
  }
}

class _HistoryCard extends StatelessWidget {
  final dynamic data;
  final bool isExpanded;
  final VoidCallback onTap;

  const _HistoryCard({
    required this.data,
    required this.isExpanded,
    required this.onTap,
  });

  // ---- date formatting ---------------------------------------------------
  String _formatDate(String? dateStr) {
    if (dateStr == null) return 'Unknown date';
    try {
      final date = DateTime.parse(dateStr);
      final months = [
        'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun',
        'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec',
      ];
      return '${months[date.month - 1]} ${date.day}, ${date.year} • '
          '${date.hour.toString().padLeft(2, '0')}:'
          '${date.minute.toString().padLeft(2, '0')}';
    } catch (e) {
      return dateStr;
    }
  }

  // ---- item helpers ------------------------------------------------------
  double _itemPrice(Map it) {
    final raw = it['unit_price'] ?? it['price'] ?? 0;
    return double.tryParse(raw.toString()) ?? 0;
  }

  double _itemQty(Map it) {
    final raw = it['quantity'] ?? it['qty'] ?? 1;
    return double.tryParse(raw.toString()) ?? 1;
  }

  double _lineSubtotal(Map it) {
    final explicit = it['subtotal'] ?? it['line_total'];
    if (explicit != null) {
      final parsed = double.tryParse(explicit.toString());
      if (parsed != null) return parsed;
    }
    return _itemPrice(it) * _itemQty(it);
  }

  double _totalFor(List items) {
    double total = 0;
    for (final raw in items) {
      if (raw is! Map) continue;
      total += _lineSubtotal(raw);
    }
    return total;
  }

  @override
  Widget build(BuildContext context) {
    final d = data;
    final items = d['items'] as List? ?? [];
    final orderId = d['order_id']?.toString() ?? '-';
    final dateStr = d['delivery_date'] ?? d['order_date'];

    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: AppColors.border.withOpacity(0.6)),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withOpacity(0.02),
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
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  // ---- Header row --------------------------------------
                  Row(
                    children: [
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'Order #$orderId',
                              style: const TextStyle(
                                fontSize: 16,
                                fontWeight: FontWeight.w700,
                                color: AppColors.textPrimary,
                              ),
                            ),
                            const SizedBox(height: 2),
                            Text(
                              _formatDate(dateStr),
                              style: const TextStyle(
                                fontSize: 12,
                                color: AppColors.textSecondary,
                              ),
                            ),
                          ],
                        ),
                      ),
                      Container(
                        padding: const EdgeInsets.symmetric(
                            horizontal: 10, vertical: 5),
                        decoration: BoxDecoration(
                          color: AppColors.success.withOpacity(0.1),
                          borderRadius: BorderRadius.circular(20),
                        ),
                        child: const Text(
                          'DELIVERED',
                          style: TextStyle(
                            fontSize: 10,
                            fontWeight: FontWeight.w800,
                            color: AppColors.success,
                          ),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Icon(
                        isExpanded
                            ? Icons.keyboard_arrow_up_rounded
                            : Icons.keyboard_arrow_down_rounded,
                        color: AppColors.textSecondary,
                      ),
                    ],
                  ),

                  // ---- Item preview when collapsed ---------------------
                  if (items.isNotEmpty && !isExpanded) ...[
                    const SizedBox(height: 8),
                    Text(
                      _buildPreviewLine(items),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 11,
                        color: AppColors.textSecondary,
                        fontWeight: FontWeight.w500,
                      ),
                    ),
                  ],

                  // ---- Expanded body -----------------------------------
                  AnimatedCrossFade(
                    firstChild:
                    const SizedBox(width: double.infinity, height: 0),
                    secondChild: Padding(
                      padding: const EdgeInsets.only(top: 16),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Divider(height: 1, color: AppColors.border),
                          const SizedBox(height: 16),

                          _buildDetailRow(
                            icon: Icons.storefront_rounded,
                            label: 'Retailer',
                            value: d['retailer_name']?.toString() ??
                                'Unknown Retailer',
                          ),
                          const SizedBox(height: 12),

                          _buildDetailRow(
                            icon: Icons.location_on_outlined,
                            label: 'Address',
                            value: d['retailer_address']?.toString() ??
                                'No address provided',
                          ),
                          const SizedBox(height: 12),

                          // Summary line (count + total)
                          _buildDetailRow(
                            icon: Icons.inventory_2_outlined,
                            label: 'Items',
                            value: items.isEmpty
                                ? 'No item details'
                                : '${items.length} item${items.length == 1 ? '' : 's'} · '
                                '₱${_totalFor(items).toStringAsFixed(2)}',
                          ),

                          // ---- Item list block -------------------------
                          if (items.isNotEmpty) ...[
                            const SizedBox(height: 16),
                            _buildItemsBlock(items),
                          ],
                        ],
                      ),
                    ),
                    crossFadeState: isExpanded
                        ? CrossFadeState.showSecond
                        : CrossFadeState.showFirst,
                    duration: const Duration(milliseconds: 300),
                    sizeCurve: Curves.easeInOut,
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }

  // ---- collapsed preview: "Napa Cabbage ×2, Radish ×1 +3 more" -----------
  String _buildPreviewLine(List items) {
    final preview = items.take(3).map((it) {
      if (it is! Map) return '';
      final name = it['product_name']?.toString() ??
          it['name']?.toString() ??
          'Item';
      final qty = _itemQty(it);
      final qtyStr =
      qty == qty.roundToDouble() ? qty.toInt().toString() : '$qty';
      return '$name ×$qtyStr';
    }).where((s) => s.isNotEmpty).join(', ');

    final extra = items.length > 3 ? ' +${items.length - 3} more' : '';
    return '$preview$extra';
  }

  // ---- one labeled detail row --------------------------------------------
  Widget _buildDetailRow({
    required IconData icon,
    required String label,
    required String value,
  }) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Container(
          padding: const EdgeInsets.all(6),
          decoration: BoxDecoration(
            color: AppColors.canvas,
            borderRadius: BorderRadius.circular(6),
          ),
          child: Icon(icon, size: 14, color: AppColors.textSecondary),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                label,
                style: const TextStyle(
                  fontSize: 10,
                  fontWeight: FontWeight.w600,
                  color: AppColors.textSecondary,
                ),
              ),
              const SizedBox(height: 2),
              Text(
                value,
                style: const TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w500,
                  color: AppColors.textPrimary,
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }

  // ---- item list block ---------------------------------------------------
  Widget _buildItemsBlock(List items) {
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppColors.canvas,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.border.withOpacity(0.6)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text(
            'ORDER ITEMS',
            style: TextStyle(
              fontSize: 10,
              fontWeight: FontWeight.w800,
              color: AppColors.textSecondary,
              letterSpacing: 0.6,
            ),
          ),
          const SizedBox(height: 8),

          ...items.map((raw) {
            if (raw is! Map) return const SizedBox.shrink();
            final name = raw['product_name']?.toString() ??
                raw['name']?.toString() ??
                'Unknown Product';
            final qty = _itemQty(raw);
            final unit = _itemPrice(raw);
            final qtyStr = qty == qty.roundToDouble()
                ? qty.toInt().toString()
                : qty.toStringAsFixed(2);

            return Padding(
              padding: const EdgeInsets.symmetric(vertical: 4),
              child: Row(
                children: [
                  Container(
                    width: 6,
                    height: 6,
                    decoration: const BoxDecoration(
                      color: AppColors.burgundy,
                      shape: BoxShape.circle,
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      name,
                      style: const TextStyle(
                        fontSize: 13,
                        fontWeight: FontWeight.w500,
                        color: AppColors.textPrimary,
                      ),
                    ),
                  ),
                  Text(
                    'x$qtyStr',
                    style: const TextStyle(
                      fontSize: 13,
                      fontWeight: FontWeight.w700,
                      color: AppColors.textSecondary,
                    ),
                  ),
                  if (unit > 0) ...[
                    const SizedBox(width: 8),
                    Text(
                      '₱${unit.toStringAsFixed(2)}',
                      style: const TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: AppColors.textSecondary,
                      ),
                    ),
                  ],
                ],
              ),
            );
          }),

          const SizedBox(height: 8),
          const Divider(height: 1, color: AppColors.border),
          const SizedBox(height: 8),
          Row(
            children: [
              const Text(
                'Subtotal',
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                  color: AppColors.textSecondary,
                ),
              ),
              const Spacer(),
              Text(
                '₱${_totalFor(items).toStringAsFixed(2)}',
                style: const TextStyle(
                  fontSize: 14,
                  fontWeight: FontWeight.w800,
                  color: AppColors.burgundy,
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}