package id.schoolcbt.exam

import android.os.SystemClock
import org.json.JSONArray
import org.json.JSONObject
import java.util.UUID

interface SessionStorage {
    fun restore(): JSONObject
    fun save(state: JSONObject)
    fun sign(id: String, value: ByteArray): String
    fun discard(id: String)
    fun clear(id: String)
}

/** Diserialisasi pada utas UI. Operasi tanda tangan berjalan di pekerja tunggal. */
class ExamSession(
    val school: School,
    private val vault: SessionStorage,
    private val elapsed: () -> Long = { SystemClock.elapsedRealtime() },
) {
    private var data = vault.restore()
    private var baseClock = 0L
    private var baseElapsed = 0L
    private var lastFocus = -3000L
    private val queue: JSONArray get() = data.optJSONArray("queue") ?: JSONArray()
    @Volatile var attempt: Long = data.optLong("attempt",0)
        private set
    val active: Boolean get() = attempt > 0
    val pending: Boolean get() = queue.length() > 0
    val masked: Boolean get() = active && data.optBoolean("local") && pending
    private val key: String get() = data.optString("key","")
    private val session: String get() = data.optString("session","")

    fun restoreAfterStop() {
        if (active) signal("APP_BACKGROUND")
    }

    fun signal(type: String) {
        if (!active) return
        val attention = type == "FOCUS_LOST"
        if (attention) {
            val now = elapsed()
            if (now - lastFocus < 3000) return
            lastFocus = now
        }
        val rows = queue
        if (!attention) {
            data.put("local",true)
            data.put("locked",true)
        }
        val distinct = (0 until rows.length()).none { rows.getJSONObject(it).getString("type") == type }
        if (distinct && rows.length() < 16) {
            rows.put(JSONObject().put("event_id",UUID.randomUUID().toString()).put("type",type))
        }
        data.put("queue",rows)
        vault.save(data)
    }

    fun claim(id: String) {
        require(!active && Protocol.validId(id))
        if (key.isNotEmpty() && key != id) vault.discard(key)
        data = JSONObject().put("key",id)
        vault.save(data)
    }

    fun bind(id: String, credential: String, now: Long) {
        require(!active && id == key && Protocol.validId(credential))
        clock(now)
        data.put("session",credential)
        vault.save(data)
    }

    fun begin(id: Long, credential: String, now: Long, locked: Boolean, generation: Int = 0) {
        require(id > 0 && Protocol.validId(session) && session == credential && (attempt == id || !active))
        clock(now)
        attempt = id
        data.put("attempt",id)
        require(acceptState(locked,generation))
        if (locked) data.put("locked",true)
        vault.save(data)
    }

    fun snapshot(): JSONObject = JSONObject()
        .put("locked",data.optBoolean("locked")).put("events",queue)
        .put("masked",masked).put("attempt",attempt)

    // Urutkan jawaban server agar heartbeat yang terlambat tidak membuka kunci yang lebih baru.
    private fun acceptState(locked: Boolean, generation: Int): Boolean {
        require(generation in 0..(Int.MAX_VALUE / 2) && (!locked || generation > 0))
        val next = generation * 2 - if (locked) 1 else 0
        if (next < data.optInt("state",0)) return false
        data.put("state",next)
        return true
    }

    fun acknowledge(event: String, status: String, now: Long, acceptedGeneration: Int) {
        require(active && status in setOf("LOCKED","IN_PROGRESS"))
        if (!acceptState(status == "LOCKED",acceptedGeneration)) return
        clock(now)
        val rows = queue
        val first = if (rows.length()>0) rows.getJSONObject(0) else null
        if (first != null && first.getString("event_id") == event) {
            require(first.getString("type") == "FOCUS_LOST" || status == "LOCKED" || acceptedGeneration > 0)
            rows.remove(0)
            data.put("queue",rows)
        }
        if (status == "LOCKED") data.put("locked",true)
        if (!pending) {
            data.put("local",false)
            data.put("locked",status == "LOCKED")
        }
        vault.save(data)
    }

    private fun clock(now: Long) {
        require(now in 1000000000L..9999999999L)
        baseClock = now
        baseElapsed = elapsed()
    }

    fun signatureTask(message: JSONObject): () -> JSONObject {
        require(message.getString("session") == session && message.getLong("attempt") == attempt && baseClock > 0)
        val nonce = UUID.randomUUID().toString()
        val time = baseClock + (elapsed() - baseElapsed) / 1000
        val id = key
        val credential = session
        val input = Protocol.canonical(school.server,message.getString("path"),message.getString("body"),
            time,nonce,credential,attempt,data.optBoolean("locked"),masked)
        return {
            JSONObject().put("X-CBT-Android",credential).put("X-CBT-Nonce",nonce)
                .put("X-CBT-Time",time.toString()).put("X-CBT-Signature",vault.sign(id,input))
        }
    }

    fun complete(id: Long, status: String) {
        require(id > 0 && status in setOf("SUBMITTED","EXPIRED"))
        if (!active) return
        require(attempt == id)
        clear()
    }

    fun clear() {
        vault.clear(key)
        data = JSONObject()
        attempt = 0L
        baseClock = 0
    }
}
