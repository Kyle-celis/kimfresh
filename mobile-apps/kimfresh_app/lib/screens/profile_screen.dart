import 'package:flutter/material.dart';
import '../services/api.dart';
import '../services/foreground_service.dart';
import '../theme/app_theme.dart';
import 'login_screen.dart';

class ProfileScreen extends StatefulWidget {
  final int driverId;
  final String driverName;
  final String role;

  const ProfileScreen({
    super.key,
    required this.driverId,
    required this.driverName,
    required this.role,
  });

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  Map<String, dynamic>? profile;
  bool loading = true;
  bool editing = false;
  bool saving = false;
  String message = '';
  bool _messageIsSuccess = false;

  // ── ONLINE/OFFLINE STATE ──
  bool _isOnline = false;
  bool _isUpdatingStatus = false;

  // ── ORDER PREFERENCE ('solo' = one order per trip, 'both' = grouped trips ok) ──
  String _orderPreference = 'both';
  bool _isUpdatingPreference = false;

  final nameController = TextEditingController();
  final phoneController = TextEditingController();
  final licenseController = TextEditingController();

  @override
  void initState() {
    super.initState();
    loadProfile();
  }

  @override
  void dispose() {
    nameController.dispose();
    phoneController.dispose();
    licenseController.dispose();
    super.dispose();
  }

  Future<void> loadProfile() async {
    setState(() => loading = true);
    final data = await ApiService.getDriverProfile(widget.driverId);
    if (!mounted) return;

    setState(() {
      profile = data.containsKey('data') ? data['data'] : data;
      loading = false;
      nameController.text = profile?['name'] ?? '';
      phoneController.text = profile?['phone'] ?? '';
      licenseController.text = profile?['license_number'] ?? profile?['license'] ?? '';

      // Sync the switch with the backend's current working status
      // 'assigned' (waiting to accept an order) and 'on_delivery' count as
      // online too, otherwise the switch would claim the driver is offline
      // while they are holding a live order.
      final currentStatus = profile?['status']?.toString().toLowerCase();
      _isOnline = const ['available', 'online', 'assigned', 'on_delivery']
          .contains(currentStatus);

      _orderPreference =
          profile?['order_preference']?.toString().toLowerCase() == 'solo'
              ? 'solo'
              : 'both';
    });
  }

  Future<void> saveProfile() async {
    setState(() {
      saving = true;
      message = '';
    });

    final result = await ApiService.updateDriverProfile(
      widget.driverId,
      nameController.text.trim(),
      phoneController.text.trim(),
      licenseController.text.trim(),
    );

    if (!mounted) return;
    setState(() => saving = false);

    if (result['success'] == true) {
      setState(() {
        editing = false;
        message = 'Profile updated successfully';
        _messageIsSuccess = true;
      });
      loadProfile();
    } else {
      setState(() {
        message = result['message'] ?? 'Update failed';
        _messageIsSuccess = false;
      });
    }
  }

  Future<void> _toggleOnlineStatus() async {
    if (_isUpdatingStatus) return;

    final goingOnline = !_isOnline;
    final newStatus = goingOnline ? 'available' : 'offline';

    setState(() => _isUpdatingStatus = true);

    final res = await ApiService.updateDriverStatus(widget.driverId, newStatus);

    if (!mounted) return;

    if (res['success'] == true) {
      setState(() {
        _isOnline = goingOnline;
        _isUpdatingStatus = false;
        // Update the local profile map so the info card pills update instantly
        if (profile != null) profile!['status'] = newStatus;
      });

      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(_isOnline ? 'You are now ONLINE' : 'You are now OFFLINE'),
          backgroundColor: _isOnline ? AppColors.success : AppColors.textSecondary,
          behavior: SnackBarBehavior.floating,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        ),
      );
    } else {
      setState(() => _isUpdatingStatus = false);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(res['message']?.toString() ?? 'Failed to update status'),
          backgroundColor: AppColors.danger,
          behavior: SnackBarBehavior.floating,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        ),
      );
    }
  }

  Future<void> _setOrderPreference(String preference) async {
    if (_isUpdatingPreference || preference == _orderPreference) return;

    final previous = _orderPreference;
    setState(() {
      _isUpdatingPreference = true;
      _orderPreference = preference;
    });

    final res =
        await ApiService.updateOrderPreference(widget.driverId, preference);

    if (!mounted) return;

    if (res['success'] == true) {
      setState(() {
        _isUpdatingPreference = false;
        if (profile != null) profile!['order_preference'] = preference;
      });
    } else {
      setState(() {
        _isUpdatingPreference = false;
        _orderPreference = previous;
      });
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            res['message']?.toString() ?? 'Failed to save order preference',
          ),
          backgroundColor: AppColors.danger,
          behavior: SnackBarBehavior.floating,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        ),
      );
    }
  }

  Future<void> logout() async {
    await ForegroundService.stop();
    ApiService.clearToken();
    if (!mounted) return;
    Navigator.pushAndRemoveUntil(
      context,
      MaterialPageRoute(builder: (_) => LoginScreen(role: widget.role)),
          (route) => false,
    );
  }

  Future<void> _confirmLogout() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (_) => Dialog(
        backgroundColor: Colors.white,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(20),
        ),
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 60,
                height: 60,
                decoration: BoxDecoration(
                  color: AppColors.danger.withOpacity(0.08),
                  shape: BoxShape.circle,
                ),
                alignment: Alignment.center,
                child: const Icon(Icons.logout_rounded,
                    color: AppColors.danger, size: 28),
              ),
              const SizedBox(height: 16),
              const Text(
                'Log out?',
                style: TextStyle(
                  fontSize: 18,
                  fontWeight: FontWeight.w700,
                  color: AppColors.textPrimary,
                ),
              ),
              const SizedBox(height: 8),
              const Text(
                'You will need to sign in again to view your deliveries.',
                textAlign: TextAlign.center,
                style: TextStyle(
                  fontSize: 13,
                  height: 1.45,
                  color: AppColors.textSecondary,
                ),
              ),
              const SizedBox(height: 22),
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton(
                      onPressed: () => Navigator.pop(context, false),
                      style: OutlinedButton.styleFrom(
                        minimumSize: const Size(0, 46),
                        side: const BorderSide(color: AppColors.border),
                        foregroundColor: AppColors.textPrimary,
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(12),
                        ),
                      ),
                      child: const Text('Cancel'),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: ElevatedButton(
                      onPressed: () => Navigator.pop(context, true),
                      style: ElevatedButton.styleFrom(
                        backgroundColor: AppColors.danger,
                        minimumSize: const Size(0, 46),
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(12),
                        ),
                      ),
                      child: const Text('Log out'),
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
    if (confirmed == true) await logout();
  }

  void _startEditing() {
    setState(() {
      editing = true;
      message = '';
    });
  }

  void _cancelEditing() {
    setState(() {
      editing = false;
      message = '';
    });
    loadProfile();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.canvas,
      appBar: AppBar(
        backgroundColor: Colors.white,
        elevation: 0,
        surfaceTintColor: Colors.transparent,
        iconTheme: const IconThemeData(color: AppColors.textPrimary),
        title: Text(
          editing ? 'Edit profile' : 'Profile',
          style: const TextStyle(
            color: AppColors.textPrimary,
            fontWeight: FontWeight.w600,
          ),
        ),
        actions: [
          if (!editing && !loading)
            Padding(
              padding: const EdgeInsets.only(right: 8),
              child: TextButton.icon(
                onPressed: _startEditing,
                icon: const Icon(Icons.edit_outlined, color: AppColors.burgundy, size: 16),
                label: const Text(
                  'Edit',
                  style: TextStyle(
                    color: AppColors.burgundy,
                    fontWeight: FontWeight.w600,
                  ),
                ),
                style: TextButton.styleFrom(
                  backgroundColor: Colors.transparent,
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(8),
                  ),
                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                ),
              ),
            ),
        ],
      ),
      body: loading
          ? const Center(child: CircularProgressIndicator())
          : SingleChildScrollView(
        padding: const EdgeInsets.fromLTRB(20, 24, 20, 32),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (!editing) _buildHeader(),
            if (!editing) const SizedBox(height: 28),

            // ── DRIVER AVAILABILITY TOGGLE ──
            if (!editing) ...[
              _buildAvailabilityToggle(),
              const SizedBox(height: 16),
              _buildOrderPreferenceCard(),
              const SizedBox(height: 16),
            ],

            if (editing) _buildEditForm() else _buildInfoCard(),
            if (message.isNotEmpty) ...[
              const SizedBox(height: 16),
              _buildMessageBanner(),
            ],
            if (!editing) ...[
              const SizedBox(height: 32),
              _buildLogoutButton(),
            ],
            const SizedBox(height: 16),
            if (!editing)
              Center(
                child: Text(
                  'KimFresh Driver · v1.0',
                  style: TextStyle(
                    fontSize: 11,
                    color: AppColors.textSecondary.withOpacity(0.55),
                    letterSpacing: 0.3,
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }

  // ── AVAILABILITY TOGGLE WIDGET ──
  Widget _buildAvailabilityToggle() {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
      decoration: BoxDecoration(
        color: _isOnline ? AppColors.success.withOpacity(0.08) : AppColors.surface,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(
          color: _isOnline ? AppColors.success : AppColors.border,
          width: 1.5,
        ),
      ),
      child: Row(
        children: [
          Container(
            width: 10,
            height: 10,
            decoration: BoxDecoration(
              color: _isOnline ? AppColors.success : AppColors.textSecondary,
              shape: BoxShape.circle,
              boxShadow: [
                if (_isOnline)
                  BoxShadow(
                    color: AppColors.success.withOpacity(0.5),
                    blurRadius: 6,
                    spreadRadius: 2,
                  ),
              ],
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  _isOnline ? 'You are Online' : 'You are Offline',
                  style: TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w800,
                    color: _isOnline ? AppColors.success : AppColors.textPrimary,
                  ),
                ),
                Text(
                  _isOnline ? 'Ready to receive orders' : 'Tap to go online',
                  style: const TextStyle(fontSize: 11, color: AppColors.textSecondary),
                ),
              ],
            ),
          ),
          Transform.scale(
            scale: 0.8,
            child: Switch(
              value: _isOnline,
              onChanged: _isUpdatingStatus ? null : (_) => _toggleOnlineStatus(),
              activeColor: Colors.white,
              activeTrackColor: AppColors.success,
              inactiveThumbColor: Colors.white,
              inactiveTrackColor: AppColors.border,
            ),
          ),
        ],
      ),
    );
  }

  // ── ORDER PREFERENCE CARD ──
  Widget _buildOrderPreferenceCard() {
    return Container(
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(Icons.tune_rounded, size: 16, color: AppColors.burgundy),
              const SizedBox(width: 8),
              const Text(
                'Orders you accept',
                style: TextStyle(
                  fontSize: 14,
                  fontWeight: FontWeight.w800,
                  color: AppColors.textPrimary,
                ),
              ),
            ],
          ),
          const SizedBox(height: 4),
          const Text(
            'Admin uses this when building trips for you.',
            style: TextStyle(fontSize: 11, color: AppColors.textSecondary),
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              _buildPreferenceOption(
                value: 'solo',
                icon: Icons.local_shipping_outlined,
                title: 'Solo only',
                subtitle: 'One order per trip.',
              ),
              const SizedBox(width: 10),
              _buildPreferenceOption(
                value: 'both',
                icon: Icons.route_outlined,
                title: 'Group OK',
                subtitle: 'Multi-stop trips too.',
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildPreferenceOption({
    required String value,
    required IconData icon,
    required String title,
    required String subtitle,
  }) {
    final selected = _orderPreference == value;

    return Expanded(
      child: InkWell(
        onTap: _isUpdatingPreference ? null : () => _setOrderPreference(value),
        borderRadius: BorderRadius.circular(14),
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
          decoration: BoxDecoration(
            color: selected
                ? AppColors.burgundy.withOpacity(0.06)
                : Colors.transparent,
            borderRadius: BorderRadius.circular(14),
            border: Border.all(
              color: selected ? AppColors.burgundy : AppColors.border,
              width: selected ? 1.6 : 1,
            ),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Icon(
                    icon,
                    size: 16,
                    color: selected
                        ? AppColors.burgundy
                        : AppColors.textSecondary,
                  ),
                  const SizedBox(width: 6),
                  Text(
                    title,
                    style: TextStyle(
                      fontSize: 13,
                      fontWeight: FontWeight.w800,
                      color: selected
                          ? AppColors.burgundy
                          : AppColors.textPrimary,
                    ),
                  ),
                  if (_isUpdatingPreference && selected) ...[
                    const SizedBox(width: 6),
                    const SizedBox(
                      width: 11,
                      height: 11,
                      child: CircularProgressIndicator(strokeWidth: 1.8),
                    ),
                  ],
                ],
              ),
              const SizedBox(height: 4),
              Text(
                subtitle,
                style: const TextStyle(
                  fontSize: 11,
                  color: AppColors.textSecondary,
                  height: 1.3,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildHeader() {
    final name = profile?['name'] ?? widget.driverName;
    final initials = _initialsFor(name);

    return Column(
      children: [
        Container(
          padding: const EdgeInsets.all(4),
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            color: AppColors.surface,
            border: Border.all(
              color: AppColors.burgundy.withOpacity(0.12),
              width: 4,
            ),
            boxShadow: [
              BoxShadow(
                color: AppColors.burgundy.withOpacity(0.10),
                blurRadius: 24,
                offset: const Offset(0, 8),
              ),
            ],
          ),
          child: Container(
            width: 88,
            height: 88,
            decoration: const BoxDecoration(
              color: AppColors.burgundy,
              shape: BoxShape.circle,
            ),
            alignment: Alignment.center,
            child: Text(
              initials,
              style: const TextStyle(
                color: Colors.white,
                fontSize: 30,
                fontWeight: FontWeight.w700,
                letterSpacing: 1,
              ),
            ),
          ),
        ),
        const SizedBox(height: 16),
        Text(
          name,
          textAlign: TextAlign.center,
          style: const TextStyle(
            fontSize: 22,
            fontWeight: FontWeight.w700,
            color: AppColors.textPrimary,
          ),
        ),
        const SizedBox(height: 4),
        Text(
          profile?['email'] ?? '',
          textAlign: TextAlign.center,
          style: const TextStyle(
            fontSize: 13,
            color: AppColors.textSecondary,
          ),
        ),
      ],
    );
  }

  Widget _buildInfoCard() {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        children: [
          _infoRow(
            icon: Icons.phone_outlined,
            label: 'Phone',
            value: profile?['phone'],
          ),
          _divider(),
          _infoRow(
            icon: Icons.badge_outlined,
            label: 'License number',
            value: profile?['license_number'] ?? profile?['license'],
          ),
          _divider(),
          _infoRow(
            icon: Icons.verified_user_outlined,
            label: 'Account status',
            value: profile?['account_status'] ?? 'approved',
            isPill: true,
          ),
          _divider(),
          _infoRow(
            icon: Icons.work_outline_rounded,
            label: 'Working status',
            value: _isOnline ? 'available' : 'offline',
            isPill: true,
          ),
          _divider(),
          _infoRow(
            icon: Icons.tune_rounded,
            label: 'Order preference',
            value: _orderPreference == 'solo' ? 'Solo only' : 'Group OK',
          ),
        ],
      ),
    );
  }

  Widget _infoRow({
    required IconData icon,
    required String label,
    required String? value,
    bool isPill = false,
  }) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 16),
      child: Row(
        children: [
          Container(
            width: 38,
            height: 38,
            decoration: BoxDecoration(
              color: AppColors.burgundy.withOpacity(0.06),
              borderRadius: BorderRadius.circular(12),
            ),
            alignment: Alignment.center,
            child: Icon(icon, size: 18, color: AppColors.burgundy),
          ),
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  label,
                  style: const TextStyle(
                    fontSize: 11,
                    color: AppColors.textSecondary,
                    letterSpacing: 0.5,
                    fontWeight: FontWeight.w500,
                  ),
                ),
                const SizedBox(height: 3),
                if (isPill)
                  _buildStatusPill(value)
                else
                  Text(
                    (value == null || value.isEmpty) ? '—' : value,
                    style: const TextStyle(
                      fontSize: 15,
                      color: AppColors.textPrimary,
                      fontWeight: FontWeight.w500,
                    ),
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _divider() => const Divider(
    height: 1,
    thickness: 1,
    color: AppColors.border,
    indent: 18,
    endIndent: 18,
  );

  Widget _buildStatusPill(String? status) {
    final value = (status ?? 'unknown').toLowerCase();
    Color color;
    switch (value) {
      case 'active':
      case 'approved':
      case 'available':
        color = AppColors.success;
        break;
      case 'offline':
        color = AppColors.textSecondary;
        break;
      case 'pending':
        color = AppColors.warning;
        break;
      case 'suspended':
      case 'rejected':
        color = AppColors.danger;
        break;
      default:
        color = AppColors.textSecondary;
    }

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(
        color: color.withOpacity(0.10),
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
            (status ?? 'Unknown').toUpperCase(),
            style: TextStyle(
              color: color,
              fontSize: 11,
              fontWeight: FontWeight.w700,
              letterSpacing: 0.5,
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildEditForm() {
    return Container(
      padding: const EdgeInsets.fromLTRB(20, 22, 20, 20),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const Text(
            'Personal information',
            style: TextStyle(
              fontSize: 14,
              fontWeight: FontWeight.w700,
              color: AppColors.textPrimary,
              letterSpacing: 0.2,
            ),
          ),
          const SizedBox(height: 18),

          const _FieldLabel('Full name'),
          TextField(
            controller: nameController,
            maxLength: 100,
            textCapitalization: TextCapitalization.words,
            style: const TextStyle(color: Colors.black),
            decoration: const InputDecoration(
              counterText: '',
              prefixIcon: Icon(Icons.person_outline_rounded,
                  color: AppColors.textSecondary),
            ),
          ),
          const SizedBox(height: 14),

          const _FieldLabel('Phone'),
          TextField(
            controller: phoneController,
            maxLength: 20,
            keyboardType: TextInputType.phone,
            style: const TextStyle(color: Colors.black),
            decoration: const InputDecoration(
              counterText: '',
              prefixIcon: Icon(Icons.phone_outlined,
                  color: AppColors.textSecondary),
            ),
          ),
          const SizedBox(height: 14),

          const _FieldLabel('License number'),
          TextField(
            controller: licenseController,
            maxLength: 50,
            textCapitalization: TextCapitalization.characters,
            style: const TextStyle(color: Colors.black),
            decoration: const InputDecoration(
              counterText: '',
              prefixIcon: Icon(Icons.badge_outlined,
                  color: AppColors.textSecondary),
            ),
          ),
          const SizedBox(height: 16),

          const _FieldLabel('Email'),
          Container(
            padding:
            const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
            decoration: BoxDecoration(
              color: AppColors.canvas,
              borderRadius: BorderRadius.circular(12),
              border: Border.all(color: AppColors.border),
            ),
            child: Row(
              children: [
                const Icon(Icons.mail_outline_rounded,
                    size: 18, color: AppColors.textSecondary),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(
                    profile?['email'] ?? '—',
                    style: const TextStyle(
                      color: AppColors.textSecondary,
                      fontSize: 14,
                    ),
                  ),
                ),
                const Icon(Icons.lock_outline_rounded,
                    size: 15, color: AppColors.textSecondary),
              ],
            ),
          ),
          const SizedBox(height: 6),
          const Text(
            'Email address cannot be changed.',
            style: TextStyle(
              fontSize: 11,
              color: AppColors.textSecondary,
              fontStyle: FontStyle.italic,
            ),
          ),
          const SizedBox(height: 24),

          Row(
            children: [
              Expanded(
                child: OutlinedButton(
                  onPressed: saving ? null : _cancelEditing,
                  style: OutlinedButton.styleFrom(
                    foregroundColor: AppColors.textPrimary,
                    minimumSize: const Size(0, 48),
                    side: const BorderSide(color: AppColors.border),
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(12),
                    ),
                    textStyle: const TextStyle(
                      fontSize: 15,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                  child: const Text('Cancel'),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: ElevatedButton(
                  onPressed: saving ? null : saveProfile,
                  style: ElevatedButton.styleFrom(
                    minimumSize: const Size(0, 48),
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(12),
                    ),
                  ),
                  child: saving
                      ? const SizedBox(
                    height: 20,
                    width: 20,
                    child: CircularProgressIndicator(
                      strokeWidth: 2,
                      color: Colors.white,
                    ),
                  )
                      : const Text('Save changes'),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildMessageBanner() {
    final color =
    _messageIsSuccess ? AppColors.success : AppColors.danger;
    final icon = _messageIsSuccess
        ? Icons.check_circle_outline_rounded
        : Icons.error_outline_rounded;

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      decoration: BoxDecoration(
        color: color.withOpacity(0.08),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: color.withOpacity(0.25)),
      ),
      child: Row(
        children: [
          Icon(icon, size: 18, color: color),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              message,
              style: TextStyle(
                color: color,
                fontSize: 13,
                fontWeight: FontWeight.w500,
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildLogoutButton() {
    return SizedBox(
      width: double.infinity,
      child: OutlinedButton.icon(
        onPressed: _confirmLogout,
        icon: const Icon(Icons.logout_rounded, size: 18),
        label: const Text('Log out'),
        style: OutlinedButton.styleFrom(
          foregroundColor: AppColors.danger,
          minimumSize: const Size(0, 50),
          side: BorderSide(color: AppColors.danger.withOpacity(0.35)),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(14),
          ),
          textStyle: const TextStyle(
            fontSize: 15,
            fontWeight: FontWeight.w600,
          ),
        ),
      ),
    );
  }

  String _initialsFor(String name) {
    final parts = name.trim().split(RegExp(r'\s+'));
    if (parts.isEmpty || parts.first.isEmpty) return '?';
    if (parts.length == 1) {
      return parts.first.substring(0, 1).toUpperCase();
    }
    return (parts.first.substring(0, 1) + parts.last.substring(0, 1))
        .toUpperCase();
  }
}

class _FieldLabel extends StatelessWidget {
  final String text;
  const _FieldLabel(this.text);

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 6, left: 2),
      child: Text(
        text,
        style: const TextStyle(
          fontSize: 12,
          fontWeight: FontWeight.w600,
          color: AppColors.textSecondary,
          letterSpacing: 0.3,
        ),
      ),
    );
  }
}