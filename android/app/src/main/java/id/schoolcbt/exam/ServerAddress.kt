package id.schoolcbt.exam

import java.net.URI
import java.util.Locale

/** Satu origin. Nama internasional harus dalam bentuk ASCII/punycode yang dapat dibandingkan. */
class ServerAddress private constructor(val origin: String) {
    fun contains(url: String): Boolean = runCatching {
        val uri = URI(url)
        base(uri) == origin && uri.rawPath.orEmpty().let { path ->
            !path.contains('\\') && !path.contains('%') && !path.contains("//") &&
                !path.split('/').any { it == ".." || it == "." }
        }
    }.getOrDefault(false)

    fun allowed(url: String, mainFrame: Boolean, attempt: Long): Boolean {
        if (!contains(url)) return false
        val path = URI(url).rawPath.orEmpty().ifEmpty { "/" }
        if (attempt > 0) {
            val shell = "/siswa/ujian/" + attempt
            if (mainFrame) return path == shell || path == "/masuk"
            if (path.startsWith(shell + "/")) return true
        }
        if (!mainFrame && (path.startsWith("/build/") || path.startsWith("/branding/") ||
                path == "/favicon.ico" || path == "/up" || path.startsWith("/media/"))) return true
        if (attempt > 0) return false
        return path in setOf("/", "/beranda", "/masuk", "/keluar", "/profil", "/profil/sandi", "/aplikasi") ||
            path.startsWith("/siswa/")
    }

    companion object {
        private val label = Regex("[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?")
        private fun base(uri: URI): String {
            require(uri.scheme.equals("https", true) && uri.rawUserInfo == null && !uri.isOpaque)
            val host = requireNotNull(uri.host).lowercase(Locale.ROOT)
            require(host.length <= 253 && host.contains('.') && host.split('.').all(label::matches))
            require(host.substringAfterLast('.').any { it in 'a'..'z' })
            require(uri.port == -1 || uri.port in 1..65535)
            return "https://" + host + if (uri.port == -1 || uri.port == 443) "" else ":" + uri.port
        }
        fun parse(address: String): ServerAddress {
            val value = address.trim()
            require(value.length in 10..256 && value.none { it.code < 33 })
            val uri = URI(value)
            require(uri.rawQuery == null && uri.rawFragment == null && uri.rawPath in listOf("", "/"))
            return ServerAddress(base(uri))
        }
    }
}
