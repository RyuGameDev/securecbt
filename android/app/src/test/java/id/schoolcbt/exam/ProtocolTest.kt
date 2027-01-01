package id.schoolcbt.exam

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertThrows
import org.junit.Assert.assertTrue
import org.junit.Test

class ProtocolTest {
    private val school = ServerAddress.parse("https://CBT.sekolah.example:443/")
    private val session = "68d05078-4959-4ac5-8b85-cdefbb98dcf5"
    private val nonce = "8e2376bd-4ce9-4194-be62-023e229968a8"

    private fun signInput(
        path: String = "/siswa/ujian/123/soal", attempt: Long = 123L,
        locked: Boolean = false, unreported: Boolean = false
    ) = String(Protocol.canonical(school,path,"{}",1700000000,nonce,session,attempt,locked,unreported))

    @Test fun normalizedAddress() {
        assertEquals("https://cbt.sekolah.example",school.origin)
        assertEquals("https://cbt.sekolah.example:8443", ServerAddress.parse(school.origin + ":8443").origin)
        assertTrue(school.contains(school.origin + "/siswa/jadwal/9"))
        assertFalse(school.contains(school.origin + ":8443/masuk"))
    }

    @Test fun rejectsNonSchoolAddresses() {
        for (input in listOf(
            "http://cbt.sekolah.example","file:///sdcard/test","javascript:alert(1)","intent://example.com",
            "https://siswa@cbt.sekolah.example","https://cbt.sekolah.example:0","https://cbt.sekolah.example:65536",
            "https://cbt.sekolah.example/masuk","https://cbt.sekolah.example?arg=a","https://cbt.sekolah.example#anchor",
            "https://127.0.0.1","https://localhost","https://foo_bar.com","https://bad..site"
        )) assertTrue(input,runCatching { ServerAddress.parse(input) }.isFailure)
    }

    @Test fun navigationIsBoundToOriginAndAttempt() {
        for (url in listOf(
            "https://cbt.sekolah.example.attacker.test/masuk","https://example.com/masuk",
            "https://cbt.sekolah.example@other.example/masuk",school.origin+"/siswa/%2e%2e/profil",
            school.origin+"/siswa/../profil",school.origin+"/admin/keamanan","content://storage"
        )) assertFalse(url,school.allowed(url,true,0))
        assertTrue(school.allowed(school.origin+"/siswa/jadwal/5",true,0))
        assertTrue(school.allowed(school.origin+"/siswa/ujian/4",true,4))
        assertFalse(school.allowed(school.origin+"/siswa/ujian/5",true,4))
        assertFalse(school.allowed(school.origin+"/siswa/ujian/4/soal",true,4))
        assertFalse(school.allowed(school.origin+"/profil",true,4))
        assertTrue(school.allowed(school.origin+"/siswa/ujian/4/soal",false,4))
        assertTrue(school.allowed(school.origin+"/build/assets/app.js",false,4))
    }

    @Test fun canonicalAgreesWithServerFormat() {
        assertEquals(listOf("CBT-1","https://cbt.sekolah.example","POST","/siswa/ujian/123/soal",
            "44136fa355b3678a1146ad16f7e8649e94fb4fc21fe77e8310c060f61caaff8a",
            "1700000000",nonce,session,"123").joinToString("\n"),signInput())
    }

    @Test fun signedRequestIsBoundToAction() {
        for(path in listOf("/siswa/ujian/123/soal?x=y","/siswa/ujian/123/buka/","/siswa/ujian/54/soal",
            "/admin/pengguna","/siswa/ujian/123/a%2fb","/siswa/jadwal/2/mulai","/siswa/ujian/123/../soal"))
            assertThrows(IllegalArgumentException::class.java) { signInput(path) }
        assertTrue(signInput("/siswa/jadwal/2/mulai",0).endsWith("\n0"))
        assertTrue(signInput("/siswa/jadwal/6/pindah",0).endsWith("\n0"))
        assertThrows(IllegalArgumentException::class.java) { signInput(attempt=0) }
    }

    @Test fun lockedDeviceRefusesWorkUntilReportAndRelease() {
        for (name in setOf("soal","simpan","gambar","kumpulkan"))
            assertThrows(IllegalArgumentException::class.java) { signInput("/siswa/ujian/123/"+name,locked=true) }
        assertThrows(IllegalArgumentException::class.java) { signInput("/siswa/ujian/123/buka",locked=true,unreported=true) }
        assertTrue(signInput("/siswa/ujian/123/koneksi",locked=true,unreported=true).contains("/koneksi"))
        assertTrue(signInput("/siswa/ujian/123/kejadian",locked=true,unreported=true).contains("/kejadian"))
        assertTrue(signInput("/siswa/ujian/123/buka",locked=true).contains("/buka"))
    }
}
