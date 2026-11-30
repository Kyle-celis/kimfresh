import 'package:flutter/material.dart';
import '../theme/colors.dart';

class OrderSensorLogSheet extends StatelessWidget {
  final List<dynamic> readings;
  final String orderId;

  const OrderSensorLogSheet({
    super.key,
    required this.readings,
    required this.orderId,
  });

  @override
  Widget build(BuildContext context) {
    final newestFirst = readings.reversed.toList();

    return Container(
      height: MediaQuery.of(context).size.height * 0.8,
      decoration: const BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
      ),
      padding: const EdgeInsets.fromLTRB(20, 12, 20, 20),
      child: SafeArea(
        top: false,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Center(
              child: Container(
                width: 44,
                height: 5,
                decoration: BoxDecoration(
                  color: AppColors.border,
                  borderRadius: BorderRadius.circular(4),
                ),
              ),
            ),
            const SizedBox(height: 16),
            Row(
              children: [
                Container(
                  width: 42,
                  height: 42,
                  decoration: BoxDecoration(
                    color: AppColors.info.withValues(alpha: 0.12),
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: const Icon(Icons.ac_unit_rounded,
                      color: AppColors.info, size: 22),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text(
                        'Cold-chain log',
                        style: TextStyle(
                            fontSize: 17,
                            fontWeight: FontWeight.w800,
                            color: AppColors.text),
                      ),
                      Text(
                        'Order #$orderId · ${readings.length} readings',
                        style: const TextStyle(
                            fontSize: 12, color: AppColors.muted),
                      ),
                    ],
                  ),
                ),
                IconButton(
                  onPressed: () => Navigator.pop(context),
                  icon: const Icon(Icons.close_rounded,
                      color: AppColors.muted),
                ),
              ],
            ),
            const SizedBox(height: 12),
            Expanded(
              child: readings.isEmpty
                  ? const Center(
                      child: Text(
                        'No sensor readings were recorded for this order.',
                        style:
                            TextStyle(fontSize: 13, color: AppColors.muted),
                      ),
                    )
                  : ListView.separated(
                      itemCount: newestFirst.length,
                      separatorBuilder: (_, _) =>
                          const Divider(height: 1, color: AppColors.border),
                      itemBuilder: (context, index) {
                        final reading = newestFirst[index];
                        final temp = _asDouble(reading['temperature']);
                        final hum = _asDouble(reading['humidity']);
                        final alert = _isAlert(reading);

                        return ListTile(
                          contentPadding:
                              const EdgeInsets.symmetric(horizontal: 4),
                          leading: Icon(
                            alert
                                ? Icons.warning_amber_rounded
                                : Icons.thermostat_rounded,
                            color:
                                alert ? AppColors.error : AppColors.success,
                          ),
                          title: Text(
                            '${temp == null ? '-' : '${temp.toStringAsFixed(1)} °C'}'
                            '  ·  '
                            '${hum == null ? '-' : '${hum.toStringAsFixed(1)} %'}',
                            style: TextStyle(
                              fontSize: 14,
                              fontWeight: FontWeight.w700,
                              color: alert
                                  ? AppColors.error
                                  : AppColors.text,
                            ),
                          ),
                          subtitle: Text(
                            _formatTime(reading['reading_timestamp']),
                            style: const TextStyle(
                                fontSize: 11, color: AppColors.muted),
                          ),
                          trailing: alert
                              ? Container(
                                  padding: const EdgeInsets.symmetric(
                                      horizontal: 8, vertical: 4),
                                  decoration: BoxDecoration(
                                    color: AppColors.error
                                        .withValues(alpha: 0.10),
                                    borderRadius: BorderRadius.circular(20),
                                  ),
                                  child: const Text(
                                    'ALERT',
                                    style: TextStyle(
                                        fontSize: 9,
                                        fontWeight: FontWeight.w800,
                                        color: AppColors.error),
                                  ),
                                )
                              : null,
                        );
                      },
                    ),
            ),
          ],
        ),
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

  String _formatTime(dynamic value) {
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
      'Dec'
    ];
    final hour = dt.hour % 12 == 0 ? 12 : dt.hour % 12;
    final minute = dt.minute.toString().padLeft(2, '0');
    final period = dt.hour >= 12 ? 'PM' : 'AM';
    return '${months[dt.month - 1]} ${dt.day}, ${dt.year}, $hour:$minute $period';
  }
}
