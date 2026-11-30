import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:geolocator/geolocator.dart';
import '../services/api.dart';
import '../services/notification_service.dart';
import '../theme/colors.dart';
import 'orders_screen.dart';
import 'retailer_profile_screen.dart';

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
  static const rSm = AppColors.rSm;
  static const rMd = AppColors.rMd;
  static const rLg = AppColors.rLg;
  static const sXs = AppColors.sXs;
  static const sSm = AppColors.sSm;
  static const sMd = AppColors.sMd;
  static const sLg = AppColors.sLg;
}

class _FilterState {
  String sort = 'popular';

  bool get hasActive => sort != 'popular';

  int get activeCount => sort != 'popular' ? 1 : 0;
}

class ProductsScreen extends StatefulWidget {
  final int retailerId;
  final String retailerName;

  ProductsScreen({
    super.key,
    required this.retailerId,
    required this.retailerName,
  });

  @override
  State<ProductsScreen> createState() => _ProductsScreenState();
}

class _ProductsScreenState extends State<ProductsScreen> {
  List<dynamic> products = [];

  Map<int, int> cart = {};
  final Map<int, int> _pending = {};

  bool _loading = true;
  bool _placing = false;
  String _query = '';
  final _FilterState _filters = _FilterState();

  String _storeWarning = '';
  String _openTime = '';
  String _closeTime = '';
  String _statusType = 'normal';
  bool _showBanner = false;
  bool? _lastStoreOpenStatus;
  bool _hasShownStartupPopup = false;
  Timer? _statusTimer;
  Timer? _bannerTimer;

  final TextEditingController _searchController = TextEditingController();
  final FocusNode _searchFocusNode = FocusNode();

  // ── NOTIFICATION STATE ──
  final List<Map<String, dynamic>> _notificationHistory = [];
  Map<int, String> _orderStatuses = {};
  bool _hasCheckedOrders = false;
  String? _activeNotificationTitle;
  String? _activeNotificationMessage;
  IconData _activeNotificationIcon = Icons.notifications_active;
  Color _activeNotificationColor = _T.brand;
  Timer? _notificationTimer;

  @override
  void initState() {
    super.initState();
    loadProducts();
    unawaited(NotificationService.init());
    _checkStoreStatus();
    _checkForOrderUpdates();

    _statusTimer = Timer.periodic(const Duration(seconds: 15), (_) {
      _checkStoreStatus();
      _checkForOrderUpdates();
    });
  }

  @override
  void dispose() {
    _statusTimer?.cancel();
    _bannerTimer?.cancel();
    _notificationTimer?.cancel();
    _searchController.dispose();
    _searchFocusNode.dispose();
    super.dispose();
  }

  Future<void> loadProducts() async {
    setState(() => _loading = true);
    _checkStoreStatus();

    final data = await ApiService.getProducts();
    if (!mounted) return;
    setState(() {
      products = data;

      cart.removeWhere((id, _) {
        final p = products.firstWhere(
              (x) => int.tryParse(x['product_id'].toString()) == id,
          orElse: () => null,
        );
        return p != null && _isOutOfStock(p);
      });

      _pending.removeWhere((id, _) {
        final p = products.firstWhere(
              (x) => int.tryParse(x['product_id'].toString()) == id,
          orElse: () => null,
        );
        return p == null || _isOutOfStock(p);
      });

      _pending.updateAll((id, qty) {
        final p = products.firstWhere(
              (x) => int.tryParse(x['product_id'].toString()) == id,
          orElse: () => null,
        );
        if (p == null) return 0;
        final stock = _getStock(p);
        final inCart = cart[id] ?? 0;
        if (stock == null) return qty;
        final remaining = stock - inCart;
        return qty > remaining ? (remaining < 0 ? 0 : remaining) : qty;
      });
      _pending.removeWhere((_, q) => q <= 0);

      _loading = false;
    });
  }

  Future<void> _checkStoreStatus() async {
    final status = await ApiService.getStoreStatus();
    if (!mounted) return;

    setState(() {
      _openTime = status['open_time'] ?? '';
      _closeTime = status['close_time'] ?? '';
    });

    final isOpen = status['is_open'] == true ||
        status['is_open'] == 1 ||
        status['is_open'] == 'true';
    final newType = isOpen ? 'normal' : 'closed';
    final newMessage = status['message'] ?? '';

    if (!_hasShownStartupPopup) {
      _hasShownStartupPopup = true;

      showDialog(
        context: context,
        barrierDismissible: false,
        builder: (ctx) => AlertDialog(
          backgroundColor: Colors.white,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(24)),
          title: Row(
            children: [
              Container(
                padding: const EdgeInsets.all(10),
                decoration: BoxDecoration(
                  color: (isOpen ? _T.success : _T.error).withOpacity(0.1),
                  shape: BoxShape.circle,
                ),
                child: Icon(
                  isOpen ? Icons.storefront_rounded : Icons.lock_outline_rounded,
                  color: isOpen ? _T.success : _T.error,
                  size: 24,
                ),
              ),
              const SizedBox(width: 12),
              Text(
                isOpen ? 'Store is Open!' : 'Store is Closed',
                style: const TextStyle(
                    fontWeight: FontWeight.bold, color: Colors.black),
              ),
            ],
          ),
          content: Text(
            isOpen
                ? 'Welcome back! The market is open. You can start adding items to your cart.'
                : 'Welcome back! The market is currently closed. You cannot place orders right now.',
            style: const TextStyle(fontSize: 14, height: 1.5, color: _T.muted),
          ),
          actionsPadding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
          actions: [
            ElevatedButton(
              onPressed: () => Navigator.pop(ctx),
              style: ElevatedButton.styleFrom(
                backgroundColor: isOpen ? _T.success : _T.error,
                foregroundColor: Colors.white,
                shape:
                RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                padding:
                const EdgeInsets.symmetric(horizontal: 24, vertical: 12),
              ),
              child: const Text('Got it',
                  style: TextStyle(fontWeight: FontWeight.bold)),
            ),
          ],
        ),
      );
    }

    if (newMessage.isNotEmpty && newMessage != _storeWarning) {
      setState(() {
        _statusType = newType;
        _storeWarning = newMessage;
        _showBanner = true;
      });

      _bannerTimer?.cancel();
      _bannerTimer = Timer(const Duration(seconds: 5), () {
        if (mounted) setState(() => _showBanner = false);
      });
    } else {
      setState(() {
        _statusType = newType;
        _storeWarning = newMessage;
      });
    }
  }

  Future<void> _checkForOrderUpdates() async {
    try {
      final orders = await ApiService.getOrders(widget.retailerId);
      if (!mounted || orders.isEmpty) return;

      final updates = <Map<String, dynamic>>[];

      for (var order in orders) {
        if (order is! Map) continue;
        final orderId = int.tryParse(order['order_id']?.toString() ?? '');
        final newStatus =
            (order['order_status'] ?? order['delivery_status'] ?? 'pending')
                .toString();

        if (orderId != null) {
          final oldStatus = _orderStatuses[orderId];
          if (oldStatus != null && oldStatus != newStatus) {
            final update = _notificationFor(orderId, newStatus);
            if (update != null) updates.add(update);
          }
          _orderStatuses[orderId] = newStatus;
        }
      }

      if (updates.isNotEmpty) {
        for (final update in updates) {
          unawaited(NotificationService.showOrderUpdate(
            orderId: update['orderId'] as int,
            status: update['status'] as String,
            title: update['title'] as String,
            body: update['message'] as String,
          ));
        }

        final latest = updates.last;
        _showOrderNotification(
          latest['title'] as String,
          latest['message'] as String,
          latest['icon'] as IconData,
          latest['color'] as Color,
        );
      }

      _hasCheckedOrders = true;
    } catch (e) {
      debugPrint('Error checking order updates: $e');
    }
  }

  Map<String, dynamic>? _notificationFor(int orderId, String status) {
    String title;
    String message;
    IconData icon;
    Color color;

    switch (status) {
      case 'approved':
      case 'confirmed':
        title = 'Order #$orderId confirmed';
        message = 'Your order has been approved and is being prepared.';
        icon = Icons.verified_rounded;
        color = _T.brand;
        break;
      case 'waiting_for_pickup':
      case 'picked_up':
        title = 'Order #$orderId picked up';
        message = 'Your order has been picked up and is on the way.';
        icon = Icons.local_shipping_rounded;
        color = _T.brand;
        break;
      case 'in_transit':
        title = 'Order #$orderId is on the way';
        message = 'Your driver is heading to your store.';
        icon = Icons.local_shipping_rounded;
        color = _T.brand;
        break;
      case 'delivered':
        title = 'Order #$orderId delivered';
        message = 'Your products have arrived safely. Check your inventory!';
        icon = Icons.check_circle_rounded;
        color = _T.success;
        break;
      case 'rejected':
        title = 'Order #$orderId rejected';
        message = 'Your order was rejected. Please check the order details.';
        icon = Icons.cancel_rounded;
        color = _T.error;
        break;
      case 'cancelled':
        title = 'Order #$orderId cancelled';
        message = 'This order has been cancelled.';
        icon = Icons.cancel_rounded;
        color = _T.error;
        break;
      default:
        title = 'Order #$orderId updated';
        message = 'Status: ${status.replaceAll('_', ' ')}';
        icon = Icons.notifications_active;
        color = _T.brand;
    }

    return {
      'orderId': orderId,
      'status': status,
      'title': title,
      'message': message,
      'icon': icon,
      'color': color,
    };
  }

  void _showOrderNotification(String title, String message, IconData icon, Color color) {
    HapticFeedback.heavyImpact();

    // Save to history
    setState(() {
      _notificationHistory.insert(0, {
        'title': title,
        'message': message,
        'icon': icon,
        'color': color,
        'time': DateTime.now(),
      });

      _activeNotificationTitle = title;
      _activeNotificationMessage = message;
      _activeNotificationIcon = icon;
      _activeNotificationColor = color;
    });

    _notificationTimer?.cancel();
    _notificationTimer = Timer(const Duration(seconds: 6), () {
      if (mounted) {
        setState(() {
          _activeNotificationTitle = null;
          _activeNotificationMessage = null;
        });
      }
    });
  }

  void _showNotificationCenter() {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) {
        return Container(
          height: MediaQuery.of(context).size.height * 0.6,
          decoration: const BoxDecoration(
            color: _T.surface,
            borderRadius: BorderRadius.vertical(top: Radius.circular(32)),
          ),
          padding: const EdgeInsets.all(20),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Center(
                child: Container(
                  height: 5, width: 48,
                  decoration: BoxDecoration(color: _T.border, borderRadius: BorderRadius.circular(4)),
                ),
              ),
              const SizedBox(height: 20),
              const Text('Notifications', style: TextStyle(fontSize: 22, fontWeight: FontWeight.w800, color: _T.text)),
              const SizedBox(height: 16),
              if (_notificationHistory.isEmpty)
                const Expanded(
                  child: Center(
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Icon(Icons.notifications_off_outlined, size: 48, color: _T.muted),
                        SizedBox(height: 12),
                        Text('No notifications yet', style: TextStyle(color: _T.muted)),
                      ],
                    ),
                  ),
                )
              else
                Expanded(
                  child: ListView.separated(
                    itemCount: _notificationHistory.length,
                    separatorBuilder: (_, __) => const Divider(),
                    itemBuilder: (_, i) {
                      final notif = _notificationHistory[i];
                      return ListTile(
                        contentPadding: EdgeInsets.zero,
                        leading: Container(
                          padding: const EdgeInsets.all(10),
                          decoration: BoxDecoration(
                            color: (notif['color'] as Color).withOpacity(0.1),
                            shape: BoxShape.circle,
                          ),
                          child: Icon(notif['icon'], color: notif['color'], size: 20),
                        ),
                        title: Text(notif['title'], style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                        subtitle: Text(notif['message'], style: const TextStyle(fontSize: 12)),
                      );
                    },
                  ),
                ),
            ],
          ),
        );
      },
    );
  }

  Color get _bannerColor {
    if (_statusType == 'closed') return _T.error;
    if (_statusType == 'normal') return _T.success;
    return _T.warning;
  }

  IconData get _bannerIcon {
    if (_statusType == 'closed') return Icons.lock_outline;
    if (_statusType == 'normal') return Icons.check_circle_outline;
    return Icons.warning_amber_rounded;
  }

  int? _getStock(dynamic p) {
    final raw = p['stock_quantity'] ?? p['stock'] ?? p['quantity'];
    if (raw == null) return null;
    if (raw is int) return raw;
    return int.tryParse(raw.toString());
  }

  bool _isOutOfStock(dynamic p) {
    final s = _getStock(p);
    return s != null && s <= 0;
  }

  double _price(dynamic p) =>
      double.tryParse(p['unit_price']?.toString() ?? '0') ?? 0;

  List<dynamic> get _visibleProducts {
    Iterable<dynamic> list = products;
    final q = _query.trim().toLowerCase();
    if (q.isNotEmpty) {
      list = list.where((p) {
        final name = (p['name'] ?? '').toString().toLowerCase();
        final sku = (p['sku'] ?? '').toString().toLowerCase();
        return name.contains(q) || sku.contains(q);
      });
    }

    final out = list.toList();
    switch (_filters.sort) {
      case 'name_asc':
        out.sort((a, b) => (a['name'] ?? '')
            .toString()
            .toLowerCase()
            .compareTo((b['name'] ?? '').toString().toLowerCase()));
        break;
      case 'name_desc':
        out.sort((a, b) => (b['name'] ?? '')
            .toString()
            .toLowerCase()
            .compareTo((a['name'] ?? '').toString().toLowerCase()));
        break;
      case 'price_asc':
        out.sort((a, b) => _price(a).compareTo(_price(b)));
        break;
      case 'price_desc':
        out.sort((a, b) => _price(b).compareTo(_price(a)));
        break;
      default:
        break;
    }
    return out;
  }

  int get _cartCount => cart.values.fold(0, (s, q) => s + q);

  int get _pendingCount => _pending.values.fold(0, (s, q) => s + q);

  double get _pendingTotal {
    double total = 0;
    _pending.forEach((id, qty) {
      final p = products.firstWhere(
            (x) => int.tryParse(x['product_id'].toString()) == id,
        orElse: () => null,
      );
      if (p != null) {
        final price = double.tryParse(p['unit_price'].toString()) ?? 0;
        total += price * qty;
      }
    });
    return total;
  }

  double get _cartTotal {
    double total = 0;
    cart.forEach((id, qty) {
      final p = products.firstWhere(
            (x) => int.tryParse(x['product_id'].toString()) == id,
        orElse: () => null,
      );
      if (p != null) {
        final price = double.tryParse(p['unit_price'].toString()) ?? 0;
        total += price * qty;
      }
    });
    return total;
  }

  int _pendingQty(int id) => _pending[id] ?? 0;
  int _cartQty(int id) => cart[id] ?? 0;

  int? _remainingRoom(int id) {
    final p = products.firstWhere(
          (x) => int.tryParse(x['product_id'].toString()) == id,
      orElse: () => null,
    );
    if (p == null) return 0;
    final stock = _getStock(p);
    if (stock == null) return null;
    final room = stock - _cartQty(id);
    return room < 0 ? 0 : room;
  }

  void _incrementPending(int id) {
    final p = products.firstWhere(
          (x) => int.tryParse(x['product_id'].toString()) == id,
      orElse: () => null,
    );
    if (p == null || _isOutOfStock(p)) return;

    final room = _remainingRoom(id);
    final current = _pendingQty(id);

    if (room != null && current >= room) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: _T.warning,
          content: Text(
            _cartQty(id) > 0
                ? 'You already have ${_cartQty(id)} in cart (stock $room left)'
                : 'Only $room available',
            style: const TextStyle(color: Colors.white),
          ),
          behavior: SnackBarBehavior.floating,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        ),
      );
      return;
    }

    setState(() => _pending[id] = current + 1);
  }

  void _decrementPending(int id) {
    final current = _pendingQty(id);
    if (current <= 0) return;
    setState(() {
      if (current - 1 <= 0) {
        _pending.remove(id);
      } else {
        _pending[id] = current - 1;
      }
    });
  }

  void _setPendingQty(int id, int newQty) {
    if (newQty <= 0) {
      setState(() => _pending.remove(id));
      return;
    }

    final room = _remainingRoom(id);
    if (room != null && newQty > room) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: _T.warning,
          content: Text('Only $room available',
              style: const TextStyle(color: Colors.white)),
          behavior: SnackBarBehavior.floating,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        ),
      );
      newQty = room;
      if (newQty <= 0) {
        setState(() => _pending.remove(id));
        return;
      }
    }

    setState(() => _pending[id] = newQty);
  }

  void _commitAllPendingToCart() {
    if (_pending.isEmpty) return;

    final clamped = <String>[];
    final skipped = <String>[];

    setState(() {
      _pending.forEach((id, qty) {
        final p = products.firstWhere(
              (x) => int.tryParse(x['product_id'].toString()) == id,
          orElse: () => null,
        );
        if (p == null || _isOutOfStock(p)) {
          skipped.add(p?['name']?.toString() ?? 'Item $id');
          return;
        }

        final name = p['name']?.toString() ?? 'Item $id';

        final stock = _getStock(p);
        final current = cart[id] ?? 0;
        if (stock != null && current + qty > stock) {
          final room = (stock - current).clamp(0, stock);
          if (room > 0) {
            cart[id] = current + room;
          }
          clamped.add(name);
          return;
        }

        cart[id] = current + qty;
      });
      _pending.clear();
    });

    final messages = <String>[];
    if (clamped.isNotEmpty) {
      messages.add('Some items were clamped to available stock.');
    }
    if (skipped.isNotEmpty) {
      messages.add('Unavailable items skipped: ${skipped.join(", ")}.');
    }

    if (messages.isNotEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: _T.warning,
          content: Text(messages.join(' '),
              style: const TextStyle(color: Colors.white)),
          behavior: SnackBarBehavior.floating,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
          duration: const Duration(seconds: 4),
        ),
      );
    } else {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: _T.success,
          content: const Text('Added to cart',
              style: TextStyle(color: Colors.white)),
          behavior: SnackBarBehavior.floating,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
          duration: const Duration(seconds: 2),
        ),
      );
    }
  }

  void _removeItem(int id) {
    setState(() {
      cart.remove(id);
      _pending.remove(id);
    });
  }

  void _clearCart() {
    setState(() {
      cart.clear();
      _pending.clear();
    });
  }

  void _applyCartEdits(Map<int, int> edited) {
    final dropped = <String>[];
    final clamped = <String>[];

    setState(() {
      final newCart = <int, int>{};
      edited.forEach((id, qty) {
        if (qty <= 0) return;
        final p = products.firstWhere(
              (x) => int.tryParse(x['product_id'].toString()) == id,
          orElse: () => null,
        );
        if (p == null) return;

        final name = p['name']?.toString() ?? 'Item $id';

        if (_isOutOfStock(p)) {
          dropped.add(name);
          return;
        }

        final stock = _getStock(p);
        if (stock != null && qty > stock) {
          newCart[id] = stock;
          clamped.add(name);
        } else {
          newCart[id] = qty;
        }
      });

      cart
        ..clear()
        ..addAll(newCart);
    });

    if (dropped.isNotEmpty || clamped.isNotEmpty) {
      final parts = <String>[];
      if (dropped.isNotEmpty) {
        parts.add('Removed unavailable: ${dropped.join(", ")}.');
      }
      if (clamped.isNotEmpty) {
        parts.add('Clamped to stock: ${clamped.join(", ")}.');
      }
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: _T.warning,
          content: Text(parts.join(' '),
              style: const TextStyle(color: Colors.white)),
          behavior: SnackBarBehavior.floating,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
          duration: const Duration(seconds: 4),
        ),
      );
    }
  }

  Future<void> placeOrder() async {
    if (cart.isEmpty || _placing) return;
    setState(() => _placing = true);

    double? lat;
    double? lng;
    try {
      bool serviceEnabled = await Geolocator.isLocationServiceEnabled();
      if (serviceEnabled) {
        LocationPermission permission = await Geolocator.checkPermission();
        if (permission == LocationPermission.denied) {
          permission = await Geolocator.requestPermission();
        }
        if (permission == LocationPermission.whileInUse ||
            permission == LocationPermission.always) {
          Position pos = await Geolocator.getCurrentPosition(
              desiredAccuracy: LocationAccuracy.high);
          lat = pos.latitude;
          lng = pos.longitude;
        }
      }
    } catch (e) {
      print('GPS Error: $e');
    }

    final items = cart.entries
        .map((e) => {'product_id': e.key, 'quantity': e.value})
        .toList();
    final result = await ApiService.placeOrder(
      widget.retailerId,
      items,
      lat: lat,
      lng: lng,
      paymentMethod: 'cash_on_hand',
    );

    if (!mounted) return;
    setState(() => _placing = false);

    final ok = result['success'] == true;
    String message = result['message'] ??
        (ok ? 'Order placed successfully' : 'Failed to place order');

    Color bgColor = ok ? _T.success : _T.error;
    if (ok && message.contains('close in')) {
      bgColor = _T.warning;
    }

    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        backgroundColor: bgColor,
        content: Text(message, style: const TextStyle(color: Colors.white)),
        duration: const Duration(seconds: 4),
        behavior: SnackBarBehavior.floating,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      ),
    );

    if (ok) {
      final newOrderId = result['order_id'];
      if (newOrderId != null && lat != null && lng != null) {
        await ApiService.saveRetailerGPS(widget.retailerId, lat, lng);
      }
      setState(() {
        cart.clear();
        _pending.clear();
      });
      _checkStoreStatus();
      _checkForOrderUpdates(); // Refresh order statuses instantly
    }
  }

  Future<void> _confirmOrder() async {
    if (cart.isEmpty) return;
    final edited = await showModalBottomSheet<Map<int, int>>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => _ReviewSheet(
        cart: cart,
        products: products,
        getStock: _getStock,
        isOutOfStock: _isOutOfStock,
      ),
    );

    if (edited == null) return;

    _applyCartEdits(edited);

    if (cart.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: _T.warning,
          content: const Text('All items removed from cart',
              style: TextStyle(color: Colors.white)),
          behavior: SnackBarBehavior.floating,
          shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(12)),
          duration: const Duration(seconds: 2),
        ),
      );
      return;
    }

    await placeOrder();
  }

  Future<void> _showFilterSheet() async {
    final result = await showModalBottomSheet<_FilterState>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) {
        final draft = _FilterState()..sort = _filters.sort;

        return StatefulBuilder(
          builder: (context, setSheet) {
            Widget chip(String label, bool selected, VoidCallback onTap) {
              return GestureDetector(
                onTap: onTap,
                child: Container(
                  padding:
                  const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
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
                            borderRadius: BorderRadius.circular(4))),
                  ),
                  const SizedBox(height: 20),
                  Row(
                    children: [
                      const Text('Sort by',
                          style: TextStyle(
                              fontSize: 20,
                              fontWeight: FontWeight.w800,
                              letterSpacing: -0.5)),
                      const Spacer(),
                      TextButton(
                        onPressed: () {
                          setSheet(() => draft.sort = 'popular');
                        },
                        child: const Text('Reset',
                            style: TextStyle(
                                color: _T.brand,
                                fontWeight: FontWeight.w700)),
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      chip('Name A–Z', draft.sort == 'name_asc', () {
                        setSheet(() => draft.sort =
                        draft.sort == 'name_asc' ? 'popular' : 'name_asc');
                      }),
                      chip('Name Z–A', draft.sort == 'name_desc', () {
                        setSheet(() => draft.sort =
                        draft.sort == 'name_desc' ? 'popular' : 'name_desc');
                      }),
                      chip('Price ↑', draft.sort == 'price_asc', () {
                        setSheet(() => draft.sort = draft.sort == 'price_asc'
                            ? 'popular'
                            : 'price_asc');
                      }),
                      chip('Price ↓', draft.sort == 'price_desc', () {
                        setSheet(() => draft.sort = draft.sort == 'price_desc'
                            ? 'popular'
                            : 'price_desc');
                      }),
                    ],
                  ),
                  const SizedBox(height: 24),
                  Row(
                    children: [
                      Expanded(
                        child: OutlinedButton(
                          onPressed: () => Navigator.pop(ctx),
                          style: OutlinedButton.styleFrom(
                            padding: const EdgeInsets.symmetric(vertical: 16),
                            shape: RoundedRectangleBorder(
                                borderRadius: BorderRadius.circular(16)),
                            side: const BorderSide(color: _T.border),
                          ),
                          child: const Text('Cancel',
                              style: TextStyle(
                                  color: _T.text,
                                  fontWeight: FontWeight.bold)),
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
                                borderRadius: BorderRadius.circular(16)),
                          ),
                          child: const Text('Apply',
                              style: TextStyle(
                                  fontWeight: FontWeight.bold, fontSize: 15)),
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            );
          },
        );
      },
    );

    if (result != null) {
      setState(() {
        _filters.sort = result.sort;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Stack(
      children: [
        Scaffold(
          backgroundColor: _T.bg,
          body: SafeArea(
            bottom: false,
            child: CustomScrollView(
              slivers: [
                SliverToBoxAdapter(
                  child: Padding(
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
                              child: const Icon(Icons.storefront,
                                  color: Colors.white, size: 20),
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
                                  'Browse Product',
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
                        Row(
                          children: [
                            // NOTIFICATION BELL BUTTON
                            GestureDetector(
                              onTap: _showNotificationCenter,
                              child: Stack(
                                clipBehavior: Clip.none,
                                children: [
                                  Container(
                                    height: 40,
                                    width: 40,
                                    decoration: BoxDecoration(
                                      color: Colors.white,
                                      shape: BoxShape.circle,
                                      border: Border.all(color: _T.border),
                                    ),
                                    alignment: Alignment.center,
                                    child: const Icon(Icons.notifications_rounded, color: _T.text, size: 20),
                                  ),
                                  if (_notificationHistory.isNotEmpty)
                                    Positioned(
                                      right: -2,
                                      top: -2,
                                      child: Container(
                                        padding: const EdgeInsets.all(4),
                                        decoration: const BoxDecoration(
                                          color: Colors.red,
                                          shape: BoxShape.circle,
                                        ),
                                        constraints: const BoxConstraints(minWidth: 16, minHeight: 16),
                                        alignment: Alignment.center,
                                        child: Text(
                                          '${_notificationHistory.length}',
                                          style: const TextStyle(color: Colors.white, fontSize: 8, fontWeight: FontWeight.bold),
                                        ),
                                      ),
                                    ),
                                ],
                              ),
                            ),
                            const SizedBox(width: 8),
                            GestureDetector(
                              onTap: () {
                                Navigator.push(
                                  context,
                                  MaterialPageRoute(
                                    builder: (_) => RetailerProfileScreen(
                                      retailerId: widget.retailerId,
                                      retailerName: widget.retailerName,
                                    ),
                                  ),
                                );
                              },
                              child: Container(
                                height: 40,
                                width: 40,
                                decoration: const BoxDecoration(
                                  color: _T.brand,
                                  shape: BoxShape.circle,
                                ),
                                alignment: Alignment.center,
                                child: Text(
                                  widget.retailerName.isNotEmpty
                                      ? widget.retailerName[0].toUpperCase()
                                      : 'R',
                                  style: const TextStyle(
                                    color: Colors.white,
                                    fontWeight: FontWeight.bold,
                                    fontSize: 18,
                                  ),
                                ),
                              ),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ),

                SliverToBoxAdapter(
                  child: AnimatedContainer(
                    duration: const Duration(milliseconds: 300),
                    curve: Curves.easeInOut,
                    height: _showBanner ? null : 0,
                    child: _showBanner
                        ? Container(
                      width: double.infinity,
                      padding: const EdgeInsets.symmetric(
                          horizontal: 20, vertical: 14),
                      color: _bannerColor,
                      child: Row(
                        children: [
                          Icon(_bannerIcon,
                              color: Colors.white, size: 22),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Text(
                              _storeWarning,
                              style: const TextStyle(
                                  color: Colors.white,
                                  fontWeight: FontWeight.bold,
                                  fontSize: 13),
                            ),
                          ),
                          GestureDetector(
                            onTap: () =>
                                setState(() => _showBanner = false),
                            child: const Icon(Icons.close_rounded,
                                color: Colors.white, size: 20),
                          )
                        ],
                      ),
                    )
                        : const SizedBox.shrink(),
                  ),
                ),
                if (!_showBanner && _storeWarning.isNotEmpty)
                  SliverToBoxAdapter(
                      child: Container(height: 4, color: _bannerColor)),

                SliverToBoxAdapter(
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(20, 8, 20, 16),
                    child: Container(
                      padding: const EdgeInsets.all(20),
                      decoration: BoxDecoration(
                        color: _T.brand,
                        borderRadius: BorderRadius.circular(20),
                      ),
                      child: Stack(
                        children: [
                          Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Container(
                                padding: const EdgeInsets.symmetric(
                                    horizontal: 10, vertical: 4),
                                decoration: BoxDecoration(
                                  color: Colors.white.withOpacity(0.2),
                                  borderRadius: BorderRadius.circular(20),
                                ),
                                child: const Text(
                                  'RESTOCK ALERT!',
                                  style: TextStyle(
                                      color: Colors.white,
                                      fontSize: 10,
                                      fontWeight: FontWeight.w700,
                                      letterSpacing: 0.5),
                                ),
                              ),
                              const SizedBox(height: 12),
                              const Text(
                                'Craving Artisanal Crunch?',
                                style: TextStyle(
                                    color: Colors.white,
                                    fontSize: 22,
                                    fontWeight: FontWeight.w800,
                                    height: 1.2),
                              ),
                              const SizedBox(height: 6),
                              Text(
                                'Stock up on fresh, quality kimchi for your store—order now for fast, chilled delivery!',
                                style: TextStyle(
                                    color: Colors.white.withOpacity(0.9),
                                    fontSize: 12,
                                    height: 1.4),
                              ),
                            ],
                          ),
                          Positioned(
                            right: -20,
                            top: -20,
                            child: Container(
                              height: 100,
                              width: 100,
                              decoration: BoxDecoration(
                                color: Colors.white.withOpacity(0.1),
                                shape: BoxShape.circle,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),

                SliverToBoxAdapter(
                  child: Column(
                    children: [
                      Padding(
                        padding: const EdgeInsets.symmetric(horizontal: 20),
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
                                  onChanged: (v) => setState(() => _query = v),
                                  style: const TextStyle(
                                      fontSize: 14,
                                      fontWeight: FontWeight.w500),
                                  decoration: const InputDecoration(
                                    hintText: 'Search product kimchi',
                                    hintStyle: TextStyle(
                                        fontSize: 14, color: _T.muted),
                                    prefixIcon: Icon(Icons.search_rounded,
                                        color: _T.muted),
                                    border: InputBorder.none,
                                    contentPadding:
                                    EdgeInsets.symmetric(vertical: 14),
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
                                  color: _filters.hasActive
                                      ? _T.brand
                                      : Colors.white,
                                  borderRadius: BorderRadius.circular(30),
                                  border: Border.all(color: _T.border),
                                ),
                                child: Stack(
                                  alignment: Alignment.center,
                                  children: [
                                    Icon(Icons.tune_rounded,
                                        color: _filters.hasActive
                                            ? Colors.white
                                            : _T.text),
                                    if (_filters.activeCount > 0)
                                      Positioned(
                                        right: 8,
                                        top: 8,
                                        child: Container(
                                          padding: const EdgeInsets.all(3),
                                          decoration: const BoxDecoration(
                                              color: Colors.white,
                                              shape: BoxShape.circle),
                                          constraints: const BoxConstraints(
                                              minWidth: 14, minHeight: 14),
                                          alignment: Alignment.center,
                                          child: Text(
                                            '${_filters.activeCount}',
                                            style: const TextStyle(
                                                fontSize: 9,
                                                fontWeight: FontWeight.w900,
                                                color: _T.brand),
                                          ),
                                        ),
                                      ),
                                  ],
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 20),
                    ],
                  ),
                ),

                if (_loading)
                  const SliverFillRemaining(
                    child: Center(
                        child: CircularProgressIndicator(color: _T.brand)),
                  )
                else if (products.isEmpty)
                  SliverFillRemaining(child: _emptyProducts())
                else if (_visibleProducts.isEmpty)
                    const SliverFillRemaining(
                      child: Center(
                          child: Text('No products match your search',
                              style: TextStyle(color: _T.muted))),
                    )
                  else
                    SliverPadding(
                      padding: const EdgeInsets.fromLTRB(20, 0, 20, 100),
                      sliver: SliverList(
                        delegate: SliverChildBuilderDelegate(
                              (context, index) {
                            final items = _visibleProducts;
                            if (items.isEmpty) return const SizedBox.shrink();
                            final p = items[index];
                            final id =
                                int.tryParse(p['product_id'].toString()) ?? 0;

                            return Padding(
                              padding: const EdgeInsets.only(bottom: 16),
                              child: _ProductBoxCard(
                                product: p,
                                pendingQty: _pendingQty(id),
                                cartQty: _cartQty(id),
                                outOfStock: _isOutOfStock(p),
                                stock: _getStock(p),
                                bgColor: _T.brand,
                                onIncrementPending: _incrementPending,
                                onDecrementPending: _decrementPending,
                                onSetPending: _setPendingQty,
                              ),
                            );
                          },
                          childCount: _visibleProducts.length,
                        ),
                      ),
                    ),
              ],
            ),
          ),

          bottomNavigationBar: SafeArea(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                if (_pendingCount > 0)
                  Padding(
                    padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
                    child: SizedBox(
                      width: double.infinity,
                      height: 52,
                      child: ElevatedButton.icon(
                        onPressed: _commitAllPendingToCart,
                        icon: const Icon(Icons.add_shopping_cart_rounded,
                            size: 20),
                        label: Text(
                          'Add $_pendingCount item${_pendingCount == 1 ? '' : 's'} to cart • ₱${_pendingTotal.toStringAsFixed(2)}',
                          style: const TextStyle(
                              fontWeight: FontWeight.bold, fontSize: 15),
                        ),
                        style: ElevatedButton.styleFrom(
                          backgroundColor: _T.brand,
                          foregroundColor: Colors.white,
                          elevation: 0,
                          shape: RoundedRectangleBorder(
                              borderRadius: BorderRadius.circular(30)),
                        ),
                      ),
                    ),
                  ),
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                  child: Container(
                    padding:
                    const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                    decoration: BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(30),
                      boxShadow: [
                        BoxShadow(
                            color: Colors.black.withOpacity(0.08),
                            blurRadius: 24,
                            offset: const Offset(0, 8)),
                      ],
                    ),
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        _buildDockIcon(
                          icon: Icons.receipt_long_rounded,
                          label: 'Orders',
                          onTap: () => Navigator.push(
                              context,
                              MaterialPageRoute(
                                builder: (_) => OrdersScreen(
                                  retailerId: widget.retailerId,
                                  retailerName: widget.retailerName,
                                ),
                              )),
                        ),
                        _buildDockIcon(
                          icon: Icons.shopping_bag_rounded,
                          label: 'Cart',
                          badgeCount: _cartCount,
                          onTap: () {
                            if (cart.isNotEmpty) {
                              _confirmOrder();
                            } else {
                              ScaffoldMessenger.of(context).showSnackBar(
                                const SnackBar(
                                    content: Text('Your cart is empty'),
                                    behavior: SnackBarBehavior.floating),
                              );
                            }
                          },
                        ),
                        _buildDockIcon(
                          icon: Icons.person_rounded,
                          label: 'Profile',
                          onTap: () => Navigator.push(
                              context,
                              MaterialPageRoute(
                                builder: (_) => RetailerProfileScreen(
                                  retailerId: widget.retailerId,
                                  retailerName: widget.retailerName,
                                ),
                              )),
                        ),
                      ],
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),

        // ── IN-APP NOTIFICATION BANNER ──
        if (_activeNotificationTitle != null)
          Positioned(
            top: MediaQuery.of(context).padding.top + 10,
            left: 16,
            right: 16,
            child: GestureDetector(
              onTap: () {
                setState(() {
                  _activeNotificationTitle = null;
                  _activeNotificationMessage = null;
                });
              },
              child: Container(
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(16),
                  boxShadow: [
                    BoxShadow(
                      color: _activeNotificationColor.withOpacity(0.3),
                      blurRadius: 20,
                      offset: const Offset(0, 8),
                    ),
                  ],
                  border: Border.all(color: _activeNotificationColor.withOpacity(0.5)),
                ),
                child: Row(
                  children: [
                    Container(
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(
                        color: _activeNotificationColor.withOpacity(0.1),
                        shape: BoxShape.circle,
                      ),
                      child: Icon(_activeNotificationIcon, color: _activeNotificationColor, size: 24),
                    ),
                    const SizedBox(width: 16),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Text(
                            _activeNotificationTitle!,
                            style: const TextStyle(
                              fontWeight: FontWeight.w800,
                              fontSize: 14,
                              color: _T.text,
                            ),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            _activeNotificationMessage!,
                            style: const TextStyle(
                              fontSize: 12,
                              color: _T.muted,
                              height: 1.3,
                            ),
                          ),
                        ],
                      ),
                    ),
                    const Icon(Icons.close_rounded, size: 18, color: _T.muted),
                  ],
                ),
              ),
            ),
          ),

        // ── PREMIUM PLACING ORDER OVERLAY ──
        if (_placing)
          Positioned.fill(
            child: Container(
              color: Colors.black.withOpacity(0.6),
              child: Center(
                child: TweenAnimationBuilder<double>(
                  tween: Tween(begin: 0.0, end: 1.0),
                  duration: const Duration(milliseconds: 400),
                  curve: Curves.easeOutCubic,
                  builder: (context, value, child) {
                    return Transform.scale(
                      scale: 0.9 + (0.1 * value),
                      child: Opacity(
                        opacity: value,
                        child: child,
                      ),
                    );
                  },
                  child: Container(
                    width: 280,
                    padding: const EdgeInsets.all(28),
                    decoration: BoxDecoration(
                      color: _T.surface,
                      borderRadius: BorderRadius.circular(32),
                      boxShadow: [
                        BoxShadow(
                          color: _T.brand.withOpacity(0.2),
                          blurRadius: 40,
                          offset: const Offset(0, 10),
                        ),
                      ],
                    ),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Container(
                          padding: const EdgeInsets.all(20),
                          decoration: BoxDecoration(
                            color: _T.brand.withOpacity(0.08),
                            shape: BoxShape.circle,
                          ),
                          child: const Icon(
                            Icons.local_shipping_rounded,
                            color: _T.brand,
                            size: 48,
                          ),
                        ),
                        const SizedBox(height: 24),

                        const Text(
                          'Placing your order...',
                          style: TextStyle(
                            fontSize: 18,
                            fontWeight: FontWeight.w800,
                            color: _T.text,
                            letterSpacing: -0.3,
                          ),
                        ),
                        const SizedBox(height: 8),
                        const Text(
                          'Please wait while we send this to the store.',
                          textAlign: TextAlign.center,
                          style: TextStyle(
                            fontSize: 13,
                            color: _T.muted,
                            height: 1.4,
                          ),
                        ),
                        const SizedBox(height: 24),

                        ClipRRect(
                          borderRadius: BorderRadius.circular(10),
                          child: const LinearProgressIndicator(
                            backgroundColor: _T.bg,
                            valueColor: AlwaysStoppedAnimation<Color>(_T.brand),
                            minHeight: 6,
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),
      ],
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
                Icon(icon, color: const Color(0xFFB0B3B8), size: 24),
                if (badgeCount > 0)
                  Positioned(
                    right: -6,
                    top: -4,
                    child: Container(
                      padding: const EdgeInsets.all(4),
                      decoration: const BoxDecoration(
                          color: _T.brand, shape: BoxShape.circle),
                      child: Text(
                        '$badgeCount',
                        style: const TextStyle(
                            color: Colors.white,
                            fontSize: 10,
                            fontWeight: FontWeight.bold),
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
                  fontWeight: FontWeight.w500),
            ),
          ],
        ),
      ),
    );
  }

  Widget _emptyProducts() {
    return const Center(
        child: Text('No products available. Pull to refresh.',
            style: TextStyle(color: _T.muted)));
  }
}

class _ProductBoxCard extends StatelessWidget {
  final dynamic product;
  final int pendingQty;
  final int cartQty;
  final bool outOfStock;
  final int? stock;
  final Color bgColor;
  final void Function(int) onIncrementPending;
  final void Function(int) onDecrementPending;
  final void Function(int, int) onSetPending;

  const _ProductBoxCard({
    required this.product,
    required this.pendingQty,
    required this.cartQty,
    required this.outOfStock,
    required this.stock,
    required this.bgColor,
    required this.onIncrementPending,
    required this.onDecrementPending,
    required this.onSetPending,
  });

  int? get _remainingRoom {
    final s = stock;
    if (s == null) return null;
    final room = s - cartQty;
    return room < 0 ? 0 : room;
  }

  bool get _canIncrement {
    final room = _remainingRoom;
    if (room == null) return true;
    return pendingQty < room;
  }

  Widget _buildStockLine() {
    if (stock == null) return const SizedBox.shrink();

    final isOOS = stock! <= 0;
    final isLow = !isOOS && stock! <= 5;

    final Color color = isOOS
        ? _T.error
        : isLow
        ? _T.warning
        : _T.muted;

    final IconData icon = isOOS
        ? Icons.remove_shopping_cart_outlined
        : isLow
        ? Icons.warning_amber_rounded
        : Icons.inventory_2_outlined;

    final String text = isOOS ? 'Out of stock' : '${stock!} in stock';

    return Padding(
      padding: const EdgeInsets.only(top: 4),
      child: Row(
        children: [
          Icon(icon, size: 12, color: color),
          const SizedBox(width: 4),
          Text(
            text,
            style: TextStyle(
              fontSize: 11,
              fontWeight: FontWeight.w600,
              color: color,
            ),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final id = int.tryParse(product['product_id'].toString()) ?? 0;
    final price =
        double.tryParse(product['unit_price']?.toString() ?? '0') ?? 0.0;
    final name = product['name']?.toString() ?? 'Unnamed';
    final imageUrl = product['image_url']?.toString();

    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: _T.border),
        boxShadow: [
          BoxShadow(
              color: Colors.black.withOpacity(0.03),
              blurRadius: 8,
              offset: const Offset(0, 2)),
        ],
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(12),
            child: SizedBox(
              width: 90,
              height: 90,
              child: (imageUrl != null && imageUrl.isNotEmpty)
                  ? Image.network(
                      imageUrl,
                      fit: BoxFit.cover,
                      loadingBuilder: (context, child, progress) => progress == null
                          ? child
                          : Container(
                              color: _T.bg,
                              alignment: Alignment.center,
                              child: const SizedBox(
                                width: 20,
                                height: 20,
                                child: CircularProgressIndicator(
                                    strokeWidth: 2, color: _T.brand),
                              ),
                            ),
                      errorBuilder: (context, error, stackTrace) => Container(
                        color: _T.bg,
                        alignment: Alignment.center,
                        child: const Icon(Icons.image, color: _T.muted),
                      ),
                    )
                  : Container(
                      color: _T.bg,
                      alignment: Alignment.center,
                      child: const Icon(Icons.image, color: _T.muted),
                    ),
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Expanded(
                      child: Text(
                        name,
                        style: const TextStyle(
                            fontSize: 15,
                            fontWeight: FontWeight.bold,
                            color: _T.text),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 4),
                Text(
                  product['description']?.toString() ??
                      'Fresh, crunchy Napa cabbage kimchi delivered temperature-monitored for longer shelf-life.',
                  style: const TextStyle(
                      fontSize: 11, color: _T.muted, height: 1.3),
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
                const SizedBox(height: 8),
                Text(
                  'Price: ₱${price.toStringAsFixed(2)}',
                  style: const TextStyle(
                      fontSize: 14,
                      fontWeight: FontWeight.w800,
                      color: _T.text),
                ),
                _buildStockLine(),
                if (cartQty > 0) ...[
                  const SizedBox(height: 4),
                  Text(
                    'In cart: $cartQty',
                    style: const TextStyle(
                        fontSize: 11,
                        color: _T.brand,
                        fontWeight: FontWeight.w700),
                  ),
                ],
                const SizedBox(height: 12),
                Row(
                  children: [
                    if (!outOfStock)
                      Container(
                        decoration: BoxDecoration(
                          border: Border.all(color: _T.border),
                          borderRadius: BorderRadius.circular(20),
                        ),
                        child: Row(
                          children: [
                            InkWell(
                              onTap: pendingQty > 0
                                  ? () => onDecrementPending(id)
                                  : null,
                              borderRadius: BorderRadius.circular(20),
                              child: Padding(
                                padding: const EdgeInsets.all(8),
                                child: Icon(
                                  Icons.remove,
                                  size: 16,
                                  color: pendingQty > 0
                                      ? _T.muted
                                      : _T.muted.withOpacity(0.35),
                                ),
                              ),
                            ),
                            SizedBox(
                              width: 28,
                              child: _QuantityInput(
                                qty: pendingQty,
                                onSubmitted: (newQty) =>
                                    onSetPending(id, newQty),
                              ),
                            ),
                            InkWell(
                              onTap: _canIncrement
                                  ? () => onIncrementPending(id)
                                  : null,
                              borderRadius: BorderRadius.circular(20),
                              child: Padding(
                                padding: const EdgeInsets.all(8),
                                child: Icon(
                                  Icons.add,
                                  size: 16,
                                  color: _canIncrement
                                      ? _T.muted
                                      : Colors.grey,
                                ),
                              ),
                            ),
                          ],
                        ),
                      )
                    else
                      Container(
                        padding: const EdgeInsets.symmetric(
                            horizontal: 12, vertical: 8),
                        decoration: BoxDecoration(
                            color: _T.bg,
                            borderRadius: BorderRadius.circular(12)),
                        child: const Text('Sold Out',
                            style: TextStyle(
                                color: _T.muted,
                                fontSize: 12,
                                fontWeight: FontWeight.bold)),
                      ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _QuantityInput extends StatefulWidget {
  final int qty;
  final void Function(int) onSubmitted;

  const _QuantityInput({required this.qty, required this.onSubmitted});

  @override
  State<_QuantityInput> createState() => _QuantityInputState();
}

class _QuantityInputState extends State<_QuantityInput> {
  late TextEditingController _controller;
  final FocusNode _focus = FocusNode();

  @override
  void initState() {
    super.initState();
    _controller = TextEditingController(text: widget.qty.toString());
    _focus.addListener(() {
      if (!_focus.hasFocus) {
        final parsed = int.tryParse(_controller.text);
        widget.onSubmitted(parsed ?? 0);
      }
    });
  }

  @override
  void didUpdateWidget(covariant _QuantityInput oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.qty != widget.qty && !_focus.hasFocus) {
      _controller.text = widget.qty.toString();
    }
  }

  @override
  void dispose() {
    _focus.dispose();
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return TextFormField(
      controller: _controller,
      focusNode: _focus,
      textAlign: TextAlign.center,
      keyboardType: TextInputType.number,
      inputFormatters: [FilteringTextInputFormatter.digitsOnly],
      style: TextStyle(
          fontSize: 14, fontWeight: FontWeight.bold, color: _T.brand),
      decoration: const InputDecoration(
        border: InputBorder.none,
        isDense: true,
        contentPadding: EdgeInsets.zero,
      ),
      onFieldSubmitted: (val) {
        final parsed = int.tryParse(val);
        widget.onSubmitted(parsed ?? 0);
        _controller.text = widget.qty.toString();
      },
      onTapOutside: (_) {
        FocusScope.of(context).unfocus();
      },
    );
  }
}

// ============================================================
// REVIEW SHEET (cart) — with editable −/qty/+ per item
// ============================================================

class _ReviewSheet extends StatefulWidget {
  final Map<int, int> cart;
  final List<dynamic> products;
  final int? Function(dynamic) getStock;
  final bool Function(dynamic) isOutOfStock;

  const _ReviewSheet({
    required this.cart,
    required this.products,
    required this.getStock,
    required this.isOutOfStock,
  });

  @override
  State<_ReviewSheet> createState() => _ReviewSheetState();
}

class _ReviewSheetState extends State<_ReviewSheet> {
  late Map<int, int> _draft;

  @override
  void initState() {
    super.initState();
    _draft = Map<int, int>.from(widget.cart);
  }

  dynamic _productFor(int id) => widget.products.firstWhere(
        (x) => int.tryParse(x['product_id'].toString()) == id,
    orElse: () => null,
  );

  int? _stockFor(int id) {
    final p = _productFor(id);
    if (p == null) return null;
    return widget.getStock(p);
  }

  bool _isOOS(int id) {
    final p = _productFor(id);
    if (p == null) return true;
    return widget.isOutOfStock(p);
  }

  double _priceFor(int id) {
    final p = _productFor(id);
    if (p == null) return 0;
    return double.tryParse(p['unit_price']?.toString() ?? '0') ?? 0;
  }

  String _nameFor(int id) {
    final p = _productFor(id);
    return p?['name']?.toString() ?? 'Product';
  }

  int get _liveCount => _draft.values.fold(0, (s, q) => s + q);

  double get _liveTotal {
    double total = 0;
    _draft.forEach((id, qty) {
      total += _priceFor(id) * qty;
    });
    return total;
  }

  void _increment(int id) {
    final stock = _stockFor(id);
    final current = _draft[id] ?? 0;
    if (stock != null && current >= stock) {
      _warn('Only $stock available for ${_nameFor(id)}');
      return;
    }
    setState(() => _draft[id] = current + 1);
  }

  void _decrement(int id) {
    final current = _draft[id] ?? 0;
    if (current <= 1) {
      setState(() => _draft.remove(id));
    } else {
      setState(() => _draft[id] = current - 1);
    }
  }

  void _setQty(int id, int newQty) {
    if (newQty <= 0) {
      setState(() => _draft.remove(id));
      return;
    }
    final stock = _stockFor(id);
    if (stock != null && newQty > stock) {
      _warn('Only $stock available for ${_nameFor(id)}');
      newQty = stock;
    }
    if (newQty <= 0) {
      setState(() => _draft.remove(id));
    } else {
      setState(() => _draft[id] = newQty);
    }
  }

  void _removeItem(int id) {
    setState(() => _draft.remove(id));
  }

  void _warn(String msg) {
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        backgroundColor: _T.warning,
        content: Text(msg, style: const TextStyle(color: Colors.white)),
        behavior: SnackBarBehavior.floating,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final isEmpty = _liveCount == 0;

    return Container(
      decoration: const BoxDecoration(
        color: _T.surface,
        borderRadius: BorderRadius.vertical(top: Radius.circular(32)),
      ),
      padding: EdgeInsets.only(
        left: 20,
        right: 20,
        top: 12,
        bottom: MediaQuery.of(context).viewInsets.bottom + 24,
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            height: 5,
            width: 48,
            decoration: BoxDecoration(
              color: _T.border,
              borderRadius: BorderRadius.circular(4),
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
                child: const Icon(Icons.shopping_bag_rounded,
                    color: _T.brand, size: 22),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text(
                      'Your cart',
                      style: TextStyle(
                        fontSize: 20,
                        fontWeight: FontWeight.w800,
                        color: _T.text,
                        letterSpacing: -0.5,
                      ),
                    ),
                    Text(
                      '$_liveCount item${_liveCount == 1 ? '' : 's'}',
                      style: const TextStyle(
                        fontSize: 12,
                        color: _T.muted,
                        fontWeight: FontWeight.w500,
                      ),
                    ),
                  ],
                ),
              ),
              if (!isEmpty)
                GestureDetector(
                  onTap: () {
                    setState(() => _draft.clear());
                    Navigator.pop(context, <int, int>{});
                    ScaffoldMessenger.of(context).showSnackBar(
                      SnackBar(
                        backgroundColor: _T.warning,
                        content: const Text(
                          'All items removed from cart',
                          style: TextStyle(color: Colors.white),
                        ),
                        behavior: SnackBarBehavior.floating,
                        shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(12)),
                        duration: const Duration(seconds: 2),
                      ),
                    );
                  },
                  child: Container(
                    height: 36,
                    width: 36,
                    decoration: BoxDecoration(
                      color: _T.error.withOpacity(0.08),
                      shape: BoxShape.circle,
                      border: Border.all(
                          color: _T.error.withOpacity(0.25)),
                    ),
                    alignment: Alignment.center,
                    child: const Icon(Icons.delete_sweep_outlined,
                        size: 18, color: _T.error),
                  ),
                ),
            ],
          ),
          const SizedBox(height: 20),

          if (isEmpty)
            _emptyCart()
          else
            ConstrainedBox(
              constraints: const BoxConstraints(maxHeight: 380),
              child: ListView.separated(
                shrinkWrap: true,
                padding: EdgeInsets.zero,
                itemCount: _draft.length,
                separatorBuilder: (_, __) => const SizedBox(height: 10),
                itemBuilder: (_, i) {
                  final entry = _draft.entries.elementAt(i);
                  final id = entry.key;
                  final qty = entry.value;
                  final oos = _isOOS(id);
                  final stock = _stockFor(id);
                  final price = _priceFor(id);
                  final name = _nameFor(id);
                  final subtotal = price * qty;

                  return Container(
                    padding: const EdgeInsets.all(12),
                    decoration: BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(14),
                      border: Border.all(color: _T.border),
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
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
                              child: const Icon(Icons.inventory_2_outlined,
                                  size: 20, color: _T.brand),
                            ),
                            const SizedBox(width: 12),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    name,
                                    style: const TextStyle(
                                      fontSize: 14,
                                      fontWeight: FontWeight.w700,
                                      color: _T.text,
                                    ),
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                  ),
                                  const SizedBox(height: 4),
                                  Text(
                                    '₱${price.toStringAsFixed(2)} each',
                                    style: const TextStyle(
                                      fontSize: 12,
                                      color: _T.muted,
                                      fontWeight: FontWeight.w500,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            Column(
                              crossAxisAlignment: CrossAxisAlignment.end,
                              children: [
                                Text(
                                  '₱${subtotal.toStringAsFixed(2)}',
                                  style: const TextStyle(
                                    fontSize: 14,
                                    fontWeight: FontWeight.w800,
                                    color: _T.text,
                                  ),
                                ),
                                const SizedBox(height: 6),
                                GestureDetector(
                                  onTap: () => _removeItem(id),
                                  child: Container(
                                    height: 28,
                                    width: 28,
                                    decoration: BoxDecoration(
                                      color: _T.error.withOpacity(0.08),
                                      shape: BoxShape.circle,
                                    ),
                                    alignment: Alignment.center,
                                    child: const Icon(
                                        Icons.delete_outline_rounded,
                                        size: 16,
                                        color: _T.error),
                                  ),
                                ),
                              ],
                            ),
                          ],
                        ),
                        const SizedBox(height: 10),
                        if (oos)
                          Container(
                            padding: const EdgeInsets.symmetric(
                                horizontal: 12, vertical: 8),
                            decoration: BoxDecoration(
                                color: _T.bg,
                                borderRadius: BorderRadius.circular(12)),
                            child: const Text('Sold Out',
                                style: TextStyle(
                                    color: _T.muted,
                                    fontSize: 12,
                                    fontWeight: FontWeight.bold)),
                          )
                        else
                          Row(
                            children: [
                              Container(
                                decoration: BoxDecoration(
                                  border: Border.all(color: _T.border),
                                  borderRadius: BorderRadius.circular(20),
                                ),
                                child: Row(
                                  children: [
                                    InkWell(
                                      onTap: () => _decrement(id),
                                      borderRadius: BorderRadius.circular(20),
                                      child: const Padding(
                                        padding: EdgeInsets.all(8),
                                        child: Icon(Icons.remove,
                                            size: 16, color: _T.muted),
                                      ),
                                    ),
                                    SizedBox(
                                      width: 32,
                                      child: _ReviewQtyInput(
                                        qty: qty,
                                        onSubmitted: (v) => _setQty(id, v),
                                      ),
                                    ),
                                    InkWell(
                                      onTap: (stock == null || qty < stock)
                                          ? () => _increment(id)
                                          : null,
                                      borderRadius: BorderRadius.circular(20),
                                      child: Padding(
                                        padding: const EdgeInsets.all(8),
                                        child: Icon(
                                          Icons.add,
                                          size: 16,
                                          color:
                                          (stock == null || qty < stock)
                                              ? _T.muted
                                              : Colors.grey,
                                        ),
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                              const SizedBox(width: 10),
                              if (stock != null)
                                Text(
                                  '$qty / $stock',
                                  style: const TextStyle(
                                      fontSize: 11, color: _T.muted),
                                ),
                            ],
                          ),
                      ],
                    ),
                  );
                },
              ),
            ),

          const SizedBox(height: 20),

          Container(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: _T.border),
            ),
            child: Row(
              children: [
                Container(
                  height: 36,
                  width: 36,
                  decoration: BoxDecoration(
                    color: _T.brand.withOpacity(0.08),
                    borderRadius: BorderRadius.circular(10),
                  ),
                  alignment: Alignment.center,
                  child: const Icon(Icons.payments_outlined,
                      size: 18, color: _T.brand),
                ),
                const SizedBox(width: 12),
                const Text(
                  'Total',
                  style: TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w600,
                    color: _T.muted,
                  ),
                ),
                const Spacer(),
                Text(
                  '₱${_liveTotal.toStringAsFixed(2)}',
                  style: const TextStyle(
                    fontSize: 22,
                    fontWeight: FontWeight.w900,
                    color: _T.brand,
                    letterSpacing: -0.5,
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 10),
          Container(
            padding:
                const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
            decoration: BoxDecoration(
              color: _T.bg,
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: _T.border),
            ),
            child: Row(
              children: [
                const Icon(Icons.account_balance_wallet_outlined,
                    size: 18, color: _T.muted),
                const SizedBox(width: 10),
                const Text(
                  'Payment method',
                  style: TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w600,
                    color: _T.muted,
                  ),
                ),
                const Spacer(),
                Container(
                  padding: const EdgeInsets.symmetric(
                      horizontal: 10, vertical: 5),
                  decoration: BoxDecoration(
                    color: _T.success.withOpacity(0.10),
                    borderRadius: BorderRadius.circular(20),
                  ),
                  child: const Text(
                    'Cash on Hand',
                    style: TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w800,
                      color: _T.success,
                    ),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),

          Row(
            children: [
              Expanded(
                child: OutlinedButton(
                  onPressed: () => Navigator.pop(context),
                  style: OutlinedButton.styleFrom(
                    padding: const EdgeInsets.symmetric(vertical: 16),
                    shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(16)),
                    side: const BorderSide(color: _T.border),
                  ),
                  child: const Text('Close',
                      style: TextStyle(
                          color: _T.text, fontWeight: FontWeight.bold)),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                flex: 2,
                child: ElevatedButton.icon(
                  onPressed: isEmpty
                      ? null
                      : () => Navigator.pop(context, _draft),
                  icon: const Icon(Icons.check_circle_rounded, size: 18),
                  label: const Text('Place order',
                      style: TextStyle(
                          fontWeight: FontWeight.bold, fontSize: 15)),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: _T.brand,
                    foregroundColor: Colors.white,
                    disabledBackgroundColor: _T.border,
                    disabledForegroundColor: _T.muted,
                    elevation: 0,
                    padding: const EdgeInsets.symmetric(vertical: 16),
                    shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(16)),
                  ),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _emptyCart() {
    return Container(
      padding: const EdgeInsets.symmetric(vertical: 40),
      alignment: Alignment.center,
      child: Column(
        children: [
          Container(
            height: 72,
            width: 72,
            decoration: BoxDecoration(
              color: _T.brand.withOpacity(0.06),
              shape: BoxShape.circle,
            ),
            alignment: Alignment.center,
            child: Icon(Icons.shopping_bag_outlined,
                size: 32, color: _T.brand.withOpacity(0.7)),
          ),
          const SizedBox(height: 16),
          const Text(
            'Your cart is empty',
            style: TextStyle(
              fontSize: 15,
              fontWeight: FontWeight.w700,
              color: _T.text,
            ),
          ),
          const SizedBox(height: 4),
          const Text(
            'Add items to place an order.',
            style: TextStyle(fontSize: 12, color: _T.muted),
          ),
        ],
      ),
    );
  }
}

class _ReviewQtyInput extends StatefulWidget {
  final int qty;
  final void Function(int) onSubmitted;

  const _ReviewQtyInput({required this.qty, required this.onSubmitted});

  @override
  State<_ReviewQtyInput> createState() => _ReviewQtyInputState();
}

class _ReviewQtyInputState extends State<_ReviewQtyInput> {
  late TextEditingController _controller;
  final FocusNode _focus = FocusNode();

  @override
  void initState() {
    super.initState();
    _controller = TextEditingController(text: widget.qty.toString());
    _focus.addListener(() {
      if (!_focus.hasFocus) {
        final parsed = int.tryParse(_controller.text);
        widget.onSubmitted(parsed ?? 0);
      }
    });
  }

  @override
  void didUpdateWidget(covariant _ReviewQtyInput oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.qty != widget.qty && !_focus.hasFocus) {
      _controller.text = widget.qty.toString();
    }
  }

  @override
  void dispose() {
    _focus.dispose();
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return TextFormField(
      controller: _controller,
      focusNode: _focus,
      textAlign: TextAlign.center,
      keyboardType: TextInputType.number,
      inputFormatters: [FilteringTextInputFormatter.digitsOnly],
      style: TextStyle(
          fontSize: 14, fontWeight: FontWeight.bold, color: _T.brand),
      decoration: const InputDecoration(
        border: InputBorder.none,
        isDense: true,
        contentPadding: EdgeInsets.zero,
      ),
      onFieldSubmitted: (val) {
        final parsed = int.tryParse(val);
        widget.onSubmitted(parsed ?? 0);
        _controller.text = widget.qty.toString();
      },
      onTapOutside: (_) {
        FocusScope.of(context).unfocus();
      },
    );
  }
}