import 'package:flutter/material.dart';

/// Gerak masuk yang halus: muncul sambil naik sedikit. Hanya memakai opacity dan transform supaya ringan di HP murah.
/// [index] membuat beberapa kartu muncul berurutan (bertingkat 50 ms), maksimal 8 tingkat agar daftar panjang tidak menunggu.
class FadeSlideIn extends StatelessWidget {
  const FadeSlideIn({super.key, required this.child, this.index = 0, this.offset = 14});

  final Widget child;
  final int index;
  final double offset;

  static const Duration _duration = Duration(milliseconds: 420);

  @override
  Widget build(BuildContext context) {
    if (MediaQuery.disableAnimationsOf(context)) {
      return child;
    }
    final delay = (index.clamp(0, 8) * 50) / (_duration.inMilliseconds + 400);

    return TweenAnimationBuilder<double>(
      tween: Tween(begin: 0, end: 1),
      duration: _duration + const Duration(milliseconds: 400),
      curve: Interval(delay, (delay + 0.65).clamp(0, 1), curve: Curves.easeOutCubic),
      child: child,
      builder: (context, value, child) => Opacity(
        opacity: value,
        child: Transform.translate(offset: Offset(0, (1 - value) * offset), child: child),
      ),
    );
  }
}

/// Mengecil sedikit saat ditekan, seperti tombol fisik. Untuk kartu dan menu yang bisa diketuk.
class PressableScale extends StatefulWidget {
  const PressableScale({super.key, required this.child, required this.onTap});

  final Widget child;
  final VoidCallback onTap;

  @override
  State<PressableScale> createState() => _PressableScaleState();
}

class _PressableScaleState extends State<PressableScale> {
  bool _down = false;

  void _set(bool down) {
    if (_down != down) {
      setState(() => _down = down);
    }
  }

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTapDown: (_) => _set(true),
      onTapUp: (_) => _set(false),
      onTapCancel: () => _set(false),
      onTap: widget.onTap,
      child: AnimatedScale(
        scale: _down ? 0.96 : 1,
        duration: const Duration(milliseconds: 140),
        curve: Curves.easeOut,
        child: widget.child,
      ),
    );
  }
}
