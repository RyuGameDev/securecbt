package id.schoolcbt.exam

import android.net.Uri
import androidx.core.net.toUri
import android.webkit.WebView
import androidx.webkit.JavaScriptReplyProxy
import androidx.webkit.WebMessageCompat
import androidx.webkit.WebViewCompat
import androidx.webkit.WebViewFeature
import org.json.JSONObject
import java.util.concurrent.Executor

class ExamBridge(
    private val web: WebView,
    private val session: ExamSession,
    private val vault: Vault,
    private val worker: Executor,
    private val onChanged: () -> Unit,
) : WebViewCompat.WebMessageListener {
    private val school = session.school.server

    fun install() {
        if (WebViewFeature.isFeatureSupported(WebViewFeature.WEB_MESSAGE_LISTENER)) {
            WebViewCompat.addWebMessageListener(web,"SchoolExam",setOf(school.origin),this)
        } else error("WebView tidak mendukung pesan aman")
    }

    override fun onPostMessage(
        view: WebView,
        message: WebMessageCompat,
        sourceOrigin: Uri,
        isMainFrame: Boolean,
        replyProxy: JavaScriptReplyProxy,
    ) {
        if (!isMainFrame || view !== web || !school.contains(sourceOrigin.toString())) return
        val url = web.url ?: return
        if (!school.contains(url)) return
        val path = url.toUri().path ?: return
        val detail = Regex("/siswa/jadwal/[1-9][0-9]*").matches(path)
        val shell = Regex("/siswa/ujian/[1-9][0-9]*").matches(path)
        if (!detail && !shell) return
        val raw = runCatching { message.data }.getOrNull() ?: return
        if(raw.length > 220000) return
        val payload = runCatching { JSONObject(raw) }.getOrNull() ?: return
        val requestId = payload.optString("request")
        if(!Protocol.validId(requestId)) return
        fun respond(value: JSONObject?) {
            runCatching {
                val reply = JSONObject().put("request",requestId).put("ok",value != null)
                if (value != null) reply.put("value",value)
                if (WebViewFeature.isFeatureSupported(WebViewFeature.WEB_MESSAGE_LISTENER)) replyProxy.postMessage(reply.toString())
            }
        }
        fun deferred(task: () -> JSONObject) {
            worker.execute {
                val result = runCatching { task() }.getOrNull()
                web.post { if (web.url == url) respond(result) }
            }
        }
        try {
            when(payload.getString("action")) {
                "hello" -> {
                    respond(JSONObject().put("version",BuildConfig.VERSION_CODE))
                    return
                }
                "provision" -> {
                    require(detail && !session.active)
                    val id = payload.getString("id")
                    session.claim(id)
                    deferred { vault.provision(id,payload.getString("challenge"),payload.getString("kind")) }
                    return
                }
                "bind" -> {
                    require(detail)
                    session.bind(payload.getString("id"),payload.getString("session"),payload.getLong("now"))
                }
                "begin" -> {
                    val attempt = payload.getLong("attempt")
                    require(shell && path == "/siswa/ujian/" + attempt)
                    session.begin(attempt,payload.getString("session"),payload.getLong("now"),payload.getBoolean("locked"),payload.getInt("generation"))
                }
                "sign" -> {
                    val endpoint = payload.getString("path")
                    require(endpoint.substringBeforeLast('/') == path)
                    if (detail) require(!session.active)
                    if (shell) require(session.active)
                    deferred(session.signatureTask(payload))
                    return
                }
                "state" -> require(shell && session.active)
                "sync" -> {
                    require(shell && session.active)
                    session.acknowledge(payload.optString("event",""),payload.getString("status"),payload.getLong("now"),payload.getInt("generation"))
                }
                "finish" -> {
                    val id = payload.getLong("attempt")
                    require(shell && path == "/siswa/ujian/" + id)
                    session.complete(id,payload.getString("status"))
                }
                else -> error("Pesan ditolak")
            }
            onChanged()
            respond(session.snapshot())
        } catch (_: Exception) { respond(null) }
    }
}
