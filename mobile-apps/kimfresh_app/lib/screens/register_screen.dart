import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';
import '../services/api.dart';
import '../services/location_service.dart';
import '../theme/colors.dart';
import 'login_screen.dart';

class RegisterScreen extends StatefulWidget {
  const RegisterScreen({super.key});

  @override
  State<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends State<RegisterScreen> {
  final _formKey = GlobalKey<FormState>();
  final firstNameController = TextEditingController();
  final lastNameController = TextEditingController();
  final emailController = TextEditingController();
  final passwordController = TextEditingController();
  final phoneController = TextEditingController();
  final storeNameController = TextEditingController();

  LatLng? _storeLocation;
  String? _storeLocationError;
  bool _obscure = true;
  String message = '';
  bool _loading = false;

  @override
  void dispose() {
    firstNameController.dispose();
    lastNameController.dispose();
    emailController.dispose();
    passwordController.dispose();
    phoneController.dispose();
    storeNameController.dispose();
    super.dispose();
  }

  Future<void> register() async {
    if (_loading) return;
    FocusScope.of(context).unfocus();
    if (!_formKey.currentState!.validate()) return;

    if (_storeLocation == null) {
      setState(() => _storeLocationError = 'Pin your store location so the driver can find it.');
      return;
    }

    final location = _storeLocation!;
    setState(() {
      _loading = true;
      message = '';
    });

    final String fullName = '${firstNameController.text.trim()} ${lastNameController.text.trim()}';

    final result = await ApiService.register(
      fullName,
      emailController.text.trim(),
      passwordController.text,
      phoneController.text.trim(),
      address: 'Pinned at ${location.latitude.toStringAsFixed(6)}, ${location.longitude.toStringAsFixed(6)}',
      storeName: storeNameController.text.trim(),
      role: 'retailer',
      lat: location.latitude,
      lng: location.longitude,
    );

    if (!mounted) return;
    setState(() => _loading = false);

    if (result['success'] == true) {
      await _showOTPDialog(
        result['retailer_id'],
        emailController.text.trim(),
      );
    } else {
      setState(() => message = result['message'] ?? 'Registration failed');
    }
  }

  Future<void> _showOTPDialog(int retailerId, String email) async {
    final verified = await showDialog<bool>(
      context: context,
      barrierDismissible: false,
      builder: (_) => _OtpVerificationDialog(
        retailerId: retailerId,
        email: email,
      ),
    );

    if (verified != true || !mounted) return;

    // Let the dialog finish its closing animation before removing the form
    // route. Navigating in the same frame can deactivate inherited widgets
    // that the dialog still depends on.
    await Future<void>.delayed(const Duration(milliseconds: 250));
    if (!mounted) return;

    Navigator.pushAndRemoveUntil(
      context,
      MaterialPageRoute(builder: (_) => const LoginScreen(role: 'retailer')),
      (route) => false,
    );
  }

  String? _validatePassword(String? value) {
    if (value == null || value.isEmpty) return 'Password is required';
    if (value.length < 8) return 'Use at least 8 characters';
    if (value.length > 72) return 'Use at most 72 characters';
    if (!RegExp(r'[A-Za-z]').hasMatch(value) ||
        !RegExp(r'[0-9]').hasMatch(value)) {
      return 'Include at least one letter and one number';
    }
    return null;
  }

  InputDecoration _decoration({required String label, required IconData icon}) {
    return InputDecoration(
      labelText: label,
      labelStyle: const TextStyle(color: Colors.grey, fontSize: 14),
      floatingLabelStyle: const TextStyle(color: AppColors.brand, fontSize: 14),
      prefixIcon: Icon(icon, color: Colors.grey, size: 20),
    );
  }

  Future<void> _pickStoreLocation() async {
    FocusScope.of(context).unfocus();
    final picked = await Navigator.of(context).push<LatLng>(
      MaterialPageRoute(
        builder: (_) => _StoreLocationPicker(
          initialLocation: _storeLocation ?? const LatLng(10.6765, 122.9500),
        ),
      ),
    );
    if (picked != null && mounted) {
      setState(() {
        _storeLocation = picked;
        _storeLocationError = null;
      });
    }
  }

  Widget _storePinField() {
    final pinned = _storeLocation != null;
    final hasError = _storeLocationError != null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        InkWell(
          onTap: () {
            FocusScope.of(context).unfocus();
            _pickStoreLocation();
          },
          borderRadius: BorderRadius.circular(12),
          child: Container(
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: pinned ? AppColors.success.withValues(alpha: 0.06) : AppColors.background,
              borderRadius: BorderRadius.circular(12),
              border: Border.all(
                color: hasError
                    ? AppColors.error
                    : (pinned ? AppColors.success.withValues(alpha: 0.42) : AppColors.border),
                width: hasError ? 1.5 : 1,
              ),
            ),
            child: Row(
              children: [
                Container(
                  width: 44,
                  height: 44,
                  decoration: BoxDecoration(
                    color: pinned
                        ? AppColors.success.withValues(alpha: 0.12)
                        : AppColors.brand.withValues(alpha: 0.08),
                    borderRadius: BorderRadius.circular(10),
                  ),
                  child: Icon(
                    pinned ? Icons.check_rounded : Icons.pin_drop_outlined,
                    color: pinned ? AppColors.success : AppColors.brand,
                    size: 22,
                  ),
                ),
                const SizedBox(width: 14),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text(
                        'Store address *',
                        style: TextStyle(fontSize: 13, fontWeight: FontWeight.w700, color: AppColors.text),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        pinned
                            ? 'Pinned at ${_storeLocation!.latitude.toStringAsFixed(6)}, ${_storeLocation!.longitude.toStringAsFixed(6)}'
                            : 'Tap the map to pin your store entrance.',
                        style: TextStyle(
                          fontSize: 12,
                          color: hasError ? AppColors.error : AppColors.muted,
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: 8),
                Icon(
                  Icons.chevron_right_rounded,
                  color: hasError ? AppColors.error : AppColors.muted,
                  size: 22,
                ),
              ],
            ),
          ),
        ),
        if (hasError) ...[
          const SizedBox(height: 8),
          Text(
            _storeLocationError!,
            style: const TextStyle(fontSize: 12, color: AppColors.error),
          ),
        ],
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      body: CustomScrollView(
        slivers: [
          SliverAppBar(
            expandedHeight: 200.0,
            floating: false,
            pinned: true,
            backgroundColor: AppColors.brand,
            leading: IconButton(
              icon: const Icon(Icons.arrow_back, color: Colors.white),
              onPressed: () => Navigator.pop(context),
            ),
            flexibleSpace: FlexibleSpaceBar(
              background: Container(
                color: AppColors.brand,
                child: SafeArea(
                  child: Padding(
                    padding: const EdgeInsets.all(24.0),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisAlignment: MainAxisAlignment.end,
                      children: [
                        Image.asset(
                          'assets/logo_white.png',
                          height: 40,
                          fit: BoxFit.contain,
                        ),
                        const SizedBox(height: 16),
                        const Text(
                          'Create account',
                          style: TextStyle(fontSize: 28, fontWeight: FontWeight.bold, color: Colors.white),
                        ),
                        const SizedBox(height: 4),
                        const Text(
                          'Join KimFresh as a retailer partner',
                          style: TextStyle(fontSize: 14, color: Colors.white70),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),
          SliverToBoxAdapter(
            child: Container(
              decoration: const BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.vertical(top: Radius.circular(30)),
              ),
              padding: const EdgeInsets.all(24),
              child: Form(
                key: _formKey,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    const Text(
                      'Personal information',
                      style: TextStyle(fontSize: 14, fontWeight: FontWeight.w700, color: AppColors.text),
                    ),
                    const SizedBox(height: 16),
                    Row(
                      children: [
                        Expanded(
                          child: TextFormField(
                            controller: firstNameController,
                            validator: (v) => v!.isEmpty ? 'Required' : null,
                            decoration: _decoration(label: 'First name *', icon: Icons.person_outline),
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: TextFormField(
                            controller: lastNameController,
                            validator: (v) => v!.isEmpty ? 'Required' : null,
                            decoration: _decoration(label: 'Last name *', icon: Icons.person_outline),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 16),
                    TextFormField(
                      controller: emailController,
                      keyboardType: TextInputType.emailAddress,
                      validator: (v) {
                        if (v == null || v.trim().isEmpty) return 'Required';
                        final ok = RegExp(r'^[\w\.\-]+@[\w\-]+\.[\w\.\-]+$').hasMatch(v.trim());
                        return ok ? null : 'Enter a valid email';
                      },
                      decoration: _decoration(label: 'Email address *', icon: Icons.mail_outline),
                    ),
                    const SizedBox(height: 16),
                    TextFormField(
                      controller: passwordController,
                      obscureText: _obscure,
                      validator: (v) => _validatePassword(v),
                      decoration: InputDecoration(
                        labelText: 'Password *',
                        prefixIcon: const Icon(Icons.lock_outline),
                        suffixIcon: IconButton(
                          icon: Icon(_obscure ? Icons.visibility_off : Icons.visibility),
                          onPressed: () => setState(() => _obscure = !_obscure),
                        ),
                      ),
                    ),
                    const SizedBox(height: 24),

                    const Text(
                      'Store details',
                      style: TextStyle(fontSize: 14, fontWeight: FontWeight.w700, color: AppColors.text),
                    ),
                    const SizedBox(height: 16),
                    TextFormField(
                      controller: storeNameController,
                      textCapitalization: TextCapitalization.words,
                      validator: (v) => (v == null || v.trim().isEmpty) ? 'Required' : null,
                      decoration: _decoration(label: 'Store name *', icon: Icons.storefront_outlined),
                    ),
                    const SizedBox(height: 16),
                    _storePinField(),
                    const SizedBox(height: 16),
                    TextFormField(
                      controller: phoneController,
                      keyboardType: TextInputType.phone,
                      validator: (v) => v!.isEmpty ? 'Required' : null,
                      decoration: _decoration(label: 'Phone number *', icon: Icons.phone_outlined),
                    ),

                    if (message.isNotEmpty) ...[
                      const SizedBox(height: 16),
                      Text(message, style: const TextStyle(color: AppColors.error, fontSize: 13)),
                    ],
                    const SizedBox(height: 32),
                    SizedBox(
                      height: 52,
                      child: ElevatedButton(
                        onPressed: _loading ? null : register,
                        style: ElevatedButton.styleFrom(
                          backgroundColor: AppColors.brand,
                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                        ),
                        child: _loading
                            ? const CircularProgressIndicator(color: Colors.white)
                            : const Text(
                                'Create account',
                                style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                              ),
                      ),
                    ),
                    const SizedBox(height: 24),
                    Row(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        const Text('Already have an account?', style: TextStyle(color: AppColors.muted)),
                        TextButton(
                          onPressed: () => Navigator.pop(context),
                          child: const Text(
                            'Sign in',
                            style: TextStyle(color: AppColors.brand, fontWeight: FontWeight.bold),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _OtpVerificationDialog extends StatefulWidget {
  final int retailerId;
  final String email;

  const _OtpVerificationDialog({
    required this.retailerId,
    required this.email,
  });

  @override
  State<_OtpVerificationDialog> createState() => _OtpVerificationDialogState();
}

class _OtpVerificationDialogState extends State<_OtpVerificationDialog> {
  final TextEditingController _otpController = TextEditingController();
  bool _isVerifying = false;
  String _error = '';

  @override
  void dispose() {
    _otpController.dispose();
    super.dispose();
  }

  Future<void> _verify() async {
    if (_isVerifying) return;
    final otp = _otpController.text.trim();
    if (otp.length != 6) {
      setState(() => _error = 'Must be 6 digits');
      return;
    }

    setState(() {
      _isVerifying = true;
      _error = '';
    });

    final res = await ApiService.verifyRetailerOTP(widget.retailerId, otp);
    if (!mounted) return;

    if (res['success'] == true) {
      Navigator.pop(context, true);
    } else {
      setState(() {
        _isVerifying = false;
        _error = res['message'] ?? 'Invalid OTP';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      backgroundColor: Colors.white,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
      title: const Text('Verify Account'),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(
            'Enter the 6-digit OTP sent to ${widget.email} to activate your account.',
            style: const TextStyle(fontSize: 14),
          ),
          const SizedBox(height: 8),
          const Text(
            'Check your spam folder if you do not see it.',
            style: TextStyle(fontSize: 12, color: AppColors.muted),
          ),
          const SizedBox(height: 16),
          TextField(
            controller: _otpController,
            keyboardType: TextInputType.number,
            textInputAction: TextInputAction.done,
            maxLength: 6,
            autofocus: true,
            autofillHints: const [AutofillHints.oneTimeCode],
            inputFormatters: [
              FilteringTextInputFormatter.digitsOnly,
              LengthLimitingTextInputFormatter(6),
            ],
            textAlign: TextAlign.center,
            style: const TextStyle(fontSize: 24, letterSpacing: 8, fontWeight: FontWeight.bold),
            onSubmitted: (_) => _verify(),
            decoration: InputDecoration(
              hintText: '000000',
              counterText: '',
              border: const OutlineInputBorder(),
              errorText: _error.isEmpty ? null : _error,
            ),
          ),
        ],
      ),
      actions: [
        TextButton(
          onPressed: _isVerifying ? null : () => Navigator.pop(context, false),
          child: const Text('Cancel', style: TextStyle(color: Colors.grey)),
        ),
        ElevatedButton(
          onPressed: _isVerifying ? null : _verify,
          child: _isVerifying
              ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
              : const Text('Verify'),
        ),
      ],
    );
  }
}

class _StoreLocationPicker extends StatefulWidget {
  final LatLng initialLocation;

  const _StoreLocationPicker({required this.initialLocation});

  @override
  State<_StoreLocationPicker> createState() => _StoreLocationPickerState();
}

class _StoreLocationPickerState extends State<_StoreLocationPicker> {
  final MapController _mapController = MapController();
  late LatLng _selected;
  bool _locating = false;

  @override
  void initState() {
    super.initState();
    _selected = widget.initialLocation;
  }

  @override
  void dispose() {
    _mapController.dispose();
    super.dispose();
  }

  Future<void> _useCurrentLocation() async {
    if (_locating) return;
    setState(() => _locating = true);
    try {
      final pos = await LocationService.getCurrentLocation()
          .timeout(const Duration(seconds: 10));
      if (pos == null) {
        _showMessage('Location unavailable. Tap the map to pin manually.');
        return;
      }
      final point = LatLng(pos.latitude, pos.longitude);
      setState(() => _selected = point);
      _mapController.move(point, 17);
    } on TimeoutException {
      _showMessage('GPS timed out. Tap the map to pin manually.');
    } catch (_) {
      _showMessage('Could not get your location. Tap the map to pin manually.');
    } finally {
      if (mounted) setState(() => _locating = false);
    }
  }

  void _showMessage(String text) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(text)));
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        backgroundColor: Colors.white,
        foregroundColor: AppColors.text,
        title: const Text('Pin store location'),
      ),
      body: Stack(
        children: [
          FlutterMap(
            mapController: _mapController,
            options: MapOptions(
              initialCenter: _selected,
              initialZoom: 17,
              minZoom: 4,
              maxZoom: 19,
              interactionOptions: const InteractionOptions(
                flags: InteractiveFlag.all & ~InteractiveFlag.rotate,
              ),
              onTap: (_, point) => setState(() => _selected = point),
            ),
            children: [
              TileLayer(
                urlTemplate: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
                userAgentPackageName: 'com.kimfresh.retailer_app',
              ),
              MarkerLayer(
                markers: [
                  Marker(
                    point: _selected,
                    width: 36,
                    height: 36,
                    child: Container(
                      decoration: BoxDecoration(
                        color: AppColors.brand,
                        shape: BoxShape.circle,
                        border: Border.all(color: Colors.white, width: 3),
                        boxShadow: const [
                          BoxShadow(color: Colors.black26, blurRadius: 6),
                        ],
                      ),
                      child: const Icon(
                        Icons.storefront,
                        color: Colors.white,
                        size: 18,
                      ),
                    ),
                  ),
                ],
              ),
            ],
          ),
          Positioned(
            top: 12,
            left: 12,
            right: 12,
            child: Card(
              elevation: 2,
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
              child: const Padding(
                padding: EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                child: Text(
                  'Tap the map to place the pin at your store entrance.',
                  style: TextStyle(fontSize: 12, color: AppColors.muted),
                ),
              ),
            ),
          ),
          Positioned(
            right: 16,
            bottom: 92,
            child: FloatingActionButton.small(
              heroTag: 'store-location-current',
              backgroundColor: Colors.white,
              foregroundColor: AppColors.brand,
              onPressed: _locating ? null : _useCurrentLocation,
              child: _locating
                  ? const SizedBox(
                      width: 18,
                      height: 18,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    )
                  : const Icon(Icons.my_location_rounded, size: 20),
            ),
          ),
          Positioned(
            left: 16,
            right: 16,
            bottom: 20,
            child: SafeArea(
              child: SizedBox(
                height: 50,
                child: ElevatedButton.icon(
                  onPressed: () => Navigator.pop(context, _selected),
                  icon: const Icon(Icons.check_rounded),
                  label: const Text(
                    'Use this location',
                    style: TextStyle(fontWeight: FontWeight.w700),
                  ),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: AppColors.brand,
                    foregroundColor: Colors.white,
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
