package id.schoolcbt.exam

import java.security.MessageDigest
import java.util.UUID

object Protocol {
    private val startPath = Regex("/siswa/jadwal/[1-9][0-9]*/(mulai|pindah)")
    private val endpoints = setOf("soal","gambar","simpan","koneksi","buka","kejadian","kumpulkan")
    private val lockedEndpoints = setOf("koneksi","kejadian","buka")
    fun digest(bytes: ByteArray): String = MessageDigest.getInstance("SHA-256").digest(bytes)
        .joinToString("") { (it.toInt() and 255).toString(16).padStart(2, '0') }

    fun validId(value: String): Boolean = runCatching { UUID.fromString(value).toString() == value }.getOrDefault(false)

    fun canonical(
        server: ServerAddress,
        path: String,
        body: String,
        time: Long,
        nonce: String,
        session: String,
        attempt: Long,
        locked: Boolean,
        unreported: Boolean,
    ): ByteArray {
        require(body.length <= 180000 && validId(nonce) && validId(session) && time in 1000000000L..9999999999L)
        if (attempt == 0L) {
            require(!locked && !unreported && startPath.matches(path))
        } else {
            val last = path.substringAfterLast('/')
            require(attempt > 0 && last in endpoints && path == "/siswa/ujian/" + attempt + "/" + last)
            if (locked) require(last in lockedEndpoints)
            if (unreported) require(last == "kejadian" || last == "koneksi")
        }
        return listOf("CBT-1",server.origin,"POST",path,digest(body.toByteArray()),time.toString(),nonce,session,attempt.toString())
            .joinToString("\n").toByteArray()
    }
}
