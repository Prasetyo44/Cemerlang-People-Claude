import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;

import 'config.dart';

/// Kesalahan yang pesannya aman ditampilkan langsung ke karyawan.
class ApiException implements Exception {
  ApiException(this.message, {this.statusCode});

  final String message;
  final int? statusCode;

  @override
  String toString() => message;
}

/// File yang diunggah lewat multipart, misalnya foto kunjungan atau nota.
class UploadFile {
  UploadFile(this.field, this.path);

  final String field;
  final String path;
}

/// Pemanggil API HRIS. Setiap permintaan membawa token login dan ID perangkat (HP terikat ke akun).
class ApiClient {
  ApiClient({http.Client? client}) : _http = client ?? http.Client();

  final http.Client _http;
  static const Duration _timeout = Duration(seconds: 60);

  String? token;
  String deviceId = '';

  /// Dipanggil bila server menolak token (misal akun dinonaktifkan), agar aplikasi kembali ke layar login.
  void Function()? onUnauthorized;

  Uri _uri(String path, [Map<String, String>? query]) =>
      Uri.parse('$apiBaseUrl/api/v1/$path').replace(queryParameters: query == null || query.isEmpty ? null : query);

  Map<String, String> get _headers => {
        'Accept': 'application/json',
        'X-Device-Id': deviceId,
        if (token != null) 'Authorization': 'Bearer $token',
      };

  Future<dynamic> get(String path, {Map<String, String>? query}) =>
      _send(() => _http.get(_uri(path, query), headers: _headers));

  Future<dynamic> post(String path, [Map<String, dynamic>? body]) => _send(() => _http.post(
        _uri(path),
        headers: {..._headers, 'Content-Type': 'application/json'},
        body: jsonEncode(body ?? {}),
      ));

  Future<dynamic> multipart(String path, Map<String, String> fields, List<UploadFile> files) => _send(() async {
        final request = http.MultipartRequest('POST', _uri(path))
          ..headers.addAll(_headers)
          ..fields.addAll(fields);
        for (final file in files) {
          request.files.add(await http.MultipartFile.fromPath(file.field, file.path));
        }
        return http.Response.fromStream(await _http.send(request));
      });

  Future<dynamic> _send(Future<http.Response> Function() request) async {
    final http.Response response;
    try {
      response = await request().timeout(_timeout);
    } on SocketException {
      throw ApiException('Tidak ada koneksi internet. Periksa sinyal lalu coba lagi.');
    } on TimeoutException {
      throw ApiException('Server terlalu lama menjawab. Coba lagi sebentar lagi.');
    } on http.ClientException {
      throw ApiException('Tidak dapat terhubung ke server. Coba lagi sebentar lagi.');
    }

    final dynamic body = response.body.isEmpty ? null : _tryDecode(response.body);

    if (response.statusCode >= 200 && response.statusCode < 300) {
      return body;
    }

    if (response.statusCode == 401 && token != null) {
      onUnauthorized?.call();
    }

    throw ApiException(messageFrom(body, response.statusCode), statusCode: response.statusCode);
  }

  static dynamic _tryDecode(String text) {
    try {
      return jsonDecode(text);
    } on FormatException {
      return null;
    }
  }

  /// Mengambil pesan yang paling berguna dari jawaban error Laravel.
  static String messageFrom(dynamic body, int statusCode) {
    if (body is Map) {
      final errors = body['errors'];
      if (errors is Map && errors.isNotEmpty) {
        final first = errors.values.first;
        if (first is List && first.isNotEmpty) {
          return first.first.toString();
        }
      }
      final message = body['message'];
      if (message is String && message.isNotEmpty) {
        return message;
      }
    }

    return switch (statusCode) {
      401 => 'Sesi login berakhir. Silakan login lagi.',
      403 => 'Anda tidak memiliki akses untuk tindakan ini.',
      404 => 'Data tidak ditemukan.',
      429 => 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.',
      >= 500 => 'Server sedang bermasalah. Hubungi IT bila berlanjut.',
      _ => 'Terjadi kesalahan ($statusCode).',
    };
  }
}
