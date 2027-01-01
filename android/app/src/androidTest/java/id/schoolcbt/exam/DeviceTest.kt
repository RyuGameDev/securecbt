package id.schoolcbt.exam

import android.util.Base64
import android.webkit.WebSettings
import androidx.test.ext.junit.runners.AndroidJUnit4
import androidx.test.platform.app.InstrumentationRegistry
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertThrows
import org.junit.Assert.assertTrue
import org.junit.Test
import org.junit.runner.RunWith
import java.security.KeyFactory
import java.security.SecureRandom
import java.security.Signature
import java.security.spec.X509EncodedKeySpec
import java.util.UUID

@RunWith(AndroidJUnit4::class)
class DeviceTest {
    private val app = InstrumentationRegistry.getInstrumentation().targetContext
    private val school = School(ServerAddress.parse("https://uji.sekolah.example"),"Uji","",1,false)
    private fun decode(s: String) = Base64.decode(s,Base64.NO_WRAP)

    @Test fun androidKeystoreSignsAndPendingLockSurvivesRestart() {
        val vault = Vault(app,school.server)
        val id = UUID.randomUUID().toString()
        val credential = UUID.randomUUID().toString()
        val bytes = ByteArray(32).apply { SecureRandom().nextBytes(this) }
        val state = ExamSession(school,vault)
        try {
            state.claim(id)
            val key = vault.provision(id,Base64.encodeToString(bytes,Base64.NO_WRAP),"supervised")
            val pub = KeyFactory.getInstance("EC").generatePublic(X509EncodedKeySpec(decode(key.getString("public_key"))))
            val signature = Signature.getInstance("SHA256withECDSA")
            signature.initVerify(pub)
            signature.update(bytes)
            assertTrue(signature.verify(decode(key.getString("signature"))))
            state.bind(id,credential,1700000000)
            state.begin(27,credential,1700000000,false)
            val request = JSONObject().put("session",credential).put("attempt",27).put("body","{}").put("path","/siswa/ujian/27/soal")
            val proof = state.signatureTask(request).invoke()
            signature.initVerify(pub)
            signature.update(Protocol.canonical(school.server,"/siswa/ujian/27/soal","{}",proof.getLong("X-CBT-Time"),
                proof.getString("X-CBT-Nonce"),credential,27,false,false))
            assertTrue(signature.verify(decode(proof.getString("X-CBT-Signature"))))
            state.signal("MULTI_WINDOW")
            state.signal("MULTI_WINDOW")
            assertTrue(state.masked)
            val reopened = ExamSession(school,Vault(app,school.server))
            reopened.begin(27,credential,1700000001,false)
            assertTrue(reopened.masked)
            assertEquals(1,reopened.snapshot().getJSONArray("events").length())
            assertThrows(IllegalArgumentException::class.java) { reopened.signatureTask(request) }
            val event = reopened.snapshot().getJSONArray("events").getJSONObject(0).getString("event_id")
            reopened.acknowledge(event,"LOCKED",1700000002,1)
            assertFalse(reopened.pending)
            assertThrows(IllegalArgumentException::class.java) { reopened.signatureTask(request) }
            reopened.acknowledge("","IN_PROGRESS",1700000003,1)
            assertTrue(reopened.signatureTask(request).invoke().has("X-CBT-Signature"))
        } finally { state.clear() }
        assertFalse(ExamSession(school,vault).active)
    }

    @Test fun webViewHasRestrictedSettings() {
        InstrumentationRegistry.getInstrumentation().runOnMainSync {
            val web = ExamWebView(app,ExamSession(school,Vault(app,school.server)),{},{},{_,_->})
            try {
                assertFalse(web.settings.allowFileAccess)
                assertFalse(web.settings.allowContentAccess)
                assertFalse(web.settings.domStorageEnabled)
                assertFalse(web.settings.javaScriptCanOpenWindowsAutomatically)
                assertEquals(WebSettings.MIXED_CONTENT_NEVER_ALLOW,web.settings.mixedContentMode)
                assertEquals(WebSettings.LOAD_NO_CACHE,web.settings.cacheMode)
                assertTrue(web.settings.safeBrowsingEnabled)
            } finally { web.destroy() }
        }
    }
}
