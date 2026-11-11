import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

/// Memilih foto dari kamera atau galeri, dikompres agar di bawah batas unggah 2 MB.
class PhotoPicker {
  static final ImagePicker _picker = ImagePicker();

  static Future<XFile?> camera({bool front = false}) => _picker.pickImage(
        source: ImageSource.camera,
        preferredCameraDevice: front ? CameraDevice.front : CameraDevice.rear,
        imageQuality: 70,
        maxWidth: 1600,
        maxHeight: 1600,
      );

  static Future<XFile?> gallery() => _picker.pickImage(source: ImageSource.gallery, imageQuality: 70, maxWidth: 1600, maxHeight: 1600);

  static Future<XFile?> cameraOrGallery(BuildContext context) async {
    final source = await showModalBottomSheet<ImageSource>(
      context: context,
      builder: (context) => SafeArea(
        child: Wrap(children: [
          ListTile(leading: const Icon(Icons.photo_camera), title: const Text('Ambil foto'), onTap: () => Navigator.pop(context, ImageSource.camera)),
          ListTile(leading: const Icon(Icons.photo_library), title: const Text('Pilih dari galeri'), onTap: () => Navigator.pop(context, ImageSource.gallery)),
        ]),
      ),
    );
    if (source == null) {
      return null;
    }
    return _picker.pickImage(source: source, imageQuality: 70, maxWidth: 1600, maxHeight: 1600);
  }
}

/// Deretan foto kecil dengan tombol tambah dan hapus.
class PhotoStrip extends StatelessWidget {
  const PhotoStrip({super.key, required this.photos, required this.onAdd, required this.onRemove, this.max = 3});

  final List<XFile> photos;
  final VoidCallback onAdd;
  final void Function(int index) onRemove;
  final int max;

  @override
  Widget build(BuildContext context) {
    return Wrap(spacing: 8, runSpacing: 8, children: [
      for (var i = 0; i < photos.length; i++)
        Chip(
          avatar: const Icon(Icons.image, size: 18),
          label: Text('Foto ${i + 1}'),
          onDeleted: () => onRemove(i),
        ),
      if (photos.length < max) ActionChip(avatar: const Icon(Icons.add_a_photo, size: 18), label: const Text('Tambah foto'), onPressed: onAdd),
    ]);
  }
}
