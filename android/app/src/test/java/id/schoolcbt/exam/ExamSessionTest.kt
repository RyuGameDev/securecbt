package id.schoolcbt.exam

import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertThrows
import org.junit.Assert.assertTrue
import org.junit.Test
import java.util.UUID

/** Pengujian mesin status di JVM. Android Keystore hanya diuji dalam DeviceTest. */
class ExamSessionTest {
    private val school = School(ServerAddress.parse("https://uji.sekolah.example"),"Sekolah Uji","",1,false)
    private val key = UUID.randomUUID().toString()
    private val credential = UUID.randomUUID().toString()
    private val epoch = 1700000000L
    private var elapsed = 0L
    private val storage = object : SessionStorage {
        var json = "{}"
        var discarded = ""
        override fun restore() = JSONObject(json)
        override fun save(state: JSONObject) { json = state.toString() }
        override fun sign(id: String,value: ByteArray): String {
            throw AssertionError("Pengujian mesin status tidak boleh menandatangani data.")
        }
        override fun discard(id: String) { discarded = id }
        override fun clear(id: String) { discard(id); json = "{}" }
    }

    private fun open(): ExamSession = ExamSession(school,storage) { elapsed }
    private fun start() = open().apply {
        claim(key)
        bind(key,credential,epoch)
        begin(13,credential,epoch,false,0)
    }
    private fun first(s: ExamSession) = s.snapshot().getJSONArray("events").getJSONObject(0).getString("event_id")
    private fun request(endpoint: String) = JSONObject().put("session",credential).put("attempt",13)
        .put("body","{}").put("path","/siswa/ujian/13/$endpoint")

    @Test fun reconnectPreservesQueueAndBlocksWorkBeforeServerRelease() {
        val s = start()
        s.signal("SCREEN_OFF")
        s.signal("SCREEN_OFF")
        val screen = first(s)
        val again = open()
        again.restoreAfterStop()
        again.begin(13,credential,epoch+1,false,0)
        assertEquals(screen,first(again))
        assertEquals(2,again.snapshot().getJSONArray("events").length())
        assertTrue(again.masked)
        assertThrows(IllegalArgumentException::class.java) { again.signatureTask(request("soal")) }
        assertThrows(IllegalArgumentException::class.java) { again.signatureTask(request("buka")) }
        again.signatureTask(request("kejadian"))
        assertThrows(IllegalArgumentException::class.java) { again.acknowledge(screen,"IN_PROGRESS",epoch+2,0) }
        again.acknowledge(screen,"LOCKED",epoch+3,1)
        assertTrue(again.masked)
        val background = first(again)
        again.acknowledge(screen,"LOCKED",epoch+3,1)
        assertEquals(background,first(again))
        again.acknowledge(background,"LOCKED",epoch+4,1)
        assertFalse(again.masked)
        assertFalse(again.pending)
        again.signatureTask(request("buka"))
        assertThrows(IllegalArgumentException::class.java) { again.signatureTask(request("simpan")) }
        again.acknowledge("","IN_PROGRESS",epoch+5,1)
        again.signatureTask(request("soal"))
    }

    @Test fun outOfOrderHeartbeatsCannotUndoNewerStateEvenAcrossRestart() {
        val s = start()
        s.acknowledge("","LOCKED",epoch+3,1)
        s.acknowledge("","IN_PROGRESS",epoch+2,0)
        assertTrue(s.snapshot().getBoolean("locked"))
        s.acknowledge("","IN_PROGRESS",epoch+4,1)
        s.acknowledge("","LOCKED",epoch+3,1)
        assertFalse(s.snapshot().getBoolean("locked"))
        s.acknowledge("","LOCKED",epoch+5,2)
        val again = open()
        again.acknowledge("","IN_PROGRESS",epoch+4,1)
        assertTrue(again.snapshot().getBoolean("locked"))
        assertThrows(IllegalArgumentException::class.java) { again.begin(13,credential,epoch+4,false,1) }
        assertThrows(IllegalArgumentException::class.java) { again.acknowledge("","LOCKED",epoch+6,0) }
        again.begin(13,credential,epoch+6,true,2)
        again.acknowledge("","IN_PROGRESS",epoch+7,2)
        assertFalse(again.snapshot().getBoolean("locked"))
    }

    @Test fun focusLossIsDebouncedAndDoesNotImplyAnAppSwitch() {
        val s = start()
        s.signal("FOCUS_LOST")
        assertFalse(s.masked)
        s.acknowledge(first(s),"IN_PROGRESS",epoch,0)
        elapsed = 1500
        s.signal("FOCUS_LOST")
        assertFalse(s.pending)
        elapsed = 3050
        s.signal("FOCUS_LOST")
        assertTrue(s.pending)
        assertFalse(s.snapshot().getBoolean("locked"))
        s.signal("APP_SWITCH")
        assertTrue(s.masked)
        s.acknowledge(first(s),"IN_PROGRESS",epoch+4,0)
        assertTrue(s.masked)
    }

    @Test fun onlyTheCurrentTerminalAttemptReleasesRestrictions() {
        val s = start()
        s.signal("MULTI_WINDOW")
        assertThrows(IllegalArgumentException::class.java) { s.complete(14,"SUBMITTED") }
        assertThrows(IllegalArgumentException::class.java) { s.complete(13,"LOCKED") }
        assertTrue(s.masked)
        s.complete(13,"EXPIRED")
        assertFalse(open().active)
        assertEquals(key,storage.discarded)
        assertFalse(s.pending)
        s.complete(13,"EXPIRED")
        start().complete(13,"SUBMITTED")
        assertFalse(open().active)
    }

    @Test fun activationRequiresMatchingBoundCredentialAndAttempt() {
        val s = open()
        s.claim(key)
        assertThrows(IllegalArgumentException::class.java) { s.begin(13,credential,epoch,false) }
        s.bind(key,credential,epoch)
        assertThrows(IllegalArgumentException::class.java) { s.begin(13,UUID.randomUUID().toString(),epoch,false) }
        s.begin(13,credential,epoch,false)
        assertThrows(IllegalArgumentException::class.java) { s.begin(14,credential,epoch,false) }
        assertThrows(IllegalArgumentException::class.java) { s.claim(UUID.randomUUID().toString()) }
        assertThrows(IllegalArgumentException::class.java) { s.bind(key,credential,epoch) }
        assertThrows(IllegalArgumentException::class.java) { s.signatureTask(request("simpan").put("attempt",14)) }
    }
}
