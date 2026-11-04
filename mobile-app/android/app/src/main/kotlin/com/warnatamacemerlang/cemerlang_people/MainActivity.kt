package com.warnatamacemerlang.cemerlang_people

import android.content.ActivityNotFoundException
import android.content.Intent
import android.net.Uri
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

class MainActivity : FlutterActivity() {
    // Membuka link (laporan PDF/cetak) di browser dan membagikan link lewat WhatsApp/email, tanpa paket Flutter tambahan.
    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "cemerlang/external").setMethodCallHandler { call, result ->
            try {
                when (call.method) {
                    "openUrl" -> {
                        val url = call.argument<String>("url")
                        if (url == null) {
                            result.error("ARG", "url kosong", null)
                        } else {
                            startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(url)))
                            result.success(null)
                        }
                    }
                    "shareText" -> {
                        val send = Intent(Intent.ACTION_SEND).apply {
                            type = "text/plain"
                            putExtra(Intent.EXTRA_TEXT, call.argument<String>("text") ?: "")
                            call.argument<String>("subject")?.let { putExtra(Intent.EXTRA_SUBJECT, it) }
                        }
                        startActivity(Intent.createChooser(send, "Kirim laporan"))
                        result.success(null)
                    }
                    else -> result.notImplemented()
                }
            } catch (error: ActivityNotFoundException) {
                result.error("NO_APP", "Tidak ada aplikasi untuk membuka link", null)
            }
        }
    }
}
