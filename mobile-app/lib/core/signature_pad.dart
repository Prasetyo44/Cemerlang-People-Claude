import 'dart:typed_data';
import 'dart:ui' as ui;

import 'package:flutter/material.dart';

import 'theme.dart';

/// Kotak tanda tangan dengan jari. Hasilnya PNG bergaris hitam dengan latar transparan, agar rapi saat dicetak di formulir.
class SignaturePadScreen extends StatefulWidget {
  const SignaturePadScreen({super.key, required this.title, this.hint = 'Minta customer tanda tangan di kotak di bawah dengan jari.'});

  final String title;
  final String hint;

  @override
  State<SignaturePadScreen> createState() => _SignaturePadScreenState();
}

class _SignaturePadScreenState extends State<SignaturePadScreen> {
  final List<List<Offset>> _strokes = [];
  Size _size = Size.zero;

  bool get _isEmpty => _strokes.every((stroke) => stroke.length < 2);

  Future<void> _save() async {
    final recorder = ui.PictureRecorder();
    final canvas = Canvas(recorder);
    const scale = 2.0;
    canvas.scale(scale);
    SignaturePainter(_strokes).paint(canvas, _size);
    final image = await recorder.endRecording().toImage((_size.width * scale).round(), (_size.height * scale).round());
    final bytes = await image.toByteData(format: ui.ImageByteFormat.png);
    if (mounted && bytes != null) {
      Navigator.pop(context, bytes.buffer.asUint8List());
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(widget.title),
        actions: [TextButton(onPressed: _strokes.isEmpty ? null : () => setState(_strokes.clear), child: const Text('Ulangi'))],
      ),
      body: SafeArea(
        child: Column(
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
              child: Text(widget.hint, style: const TextStyle(color: AppTheme.muted)),
            ),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 16),
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(20),
                    border: Border.all(color: const Color(0xFFE4DDD0)),
                  ),
                  child: ClipRRect(
                    borderRadius: BorderRadius.circular(20),
                    child: LayoutBuilder(
                      builder: (context, constraints) {
                        _size = constraints.biggest;
                        return GestureDetector(
                          onPanStart: (details) => setState(() => _strokes.add([details.localPosition])),
                          onPanUpdate: (details) => setState(() => _strokes.last.add(details.localPosition)),
                          child: CustomPaint(painter: SignaturePainter(_strokes), size: Size.infinite),
                        );
                      },
                    ),
                  ),
                ),
              ),
            ),
            Padding(
              padding: const EdgeInsets.all(16),
              child: SizedBox(
                width: double.infinity,
                child: FilledButton.icon(onPressed: _isEmpty ? null : _save, icon: const Icon(Icons.check), label: const Text('Simpan tanda tangan')),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class SignaturePainter extends CustomPainter {
  SignaturePainter(this.strokes);

  final List<List<Offset>> strokes;

  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()
      ..color = Colors.black
      ..strokeWidth = 3
      ..strokeCap = StrokeCap.round
      ..strokeJoin = StrokeJoin.round
      ..style = PaintingStyle.stroke;
    for (final stroke in strokes) {
      if (stroke.length < 2) {
        continue;
      }
      final path = Path()..moveTo(stroke.first.dx, stroke.first.dy);
      for (final point in stroke.skip(1)) {
        path.lineTo(point.dx, point.dy);
      }
      canvas.drawPath(path, paint);
    }
  }

  @override
  bool shouldRepaint(SignaturePainter oldDelegate) => true;
}

/// Pratinjau kecil tanda tangan yang sudah dibuat.
class SignaturePreview extends StatelessWidget {
  const SignaturePreview(this.bytes, {super.key});

  final Uint8List bytes;

  @override
  Widget build(BuildContext context) => Container(
    height: 90,
    width: double.infinity,
    decoration: BoxDecoration(
      color: Colors.white,
      borderRadius: BorderRadius.circular(16),
      border: Border.all(color: const Color(0xFFE4DDD0)),
    ),
    child: Image.memory(bytes, fit: BoxFit.contain),
  );
}
