package id.schoolcbt.exam

import org.json.JSONObject
import java.net.URL
import javax.net.ssl.HttpsURLConnection

data class School(val server: ServerAddress, val name: String, val npsn: String, val min: Int, val managed: Boolean) {
    companion object {
        fun fetch(server: ServerAddress): School {
            val connection = URL(server.origin + "/identitas-sekolah").openConnection() as HttpsURLConnection
            try {
                connection.connectTimeout = 8000
                connection.readTimeout = 8000
                connection.instanceFollowRedirects = false
                connection.useCaches = false
                connection.setRequestProperty("Accept","application/json")
                require(connection.responseCode == 200 && connection.contentType.orEmpty().startsWith("application/json"))
                val data = connection.inputStream.bufferedReader(Charsets.UTF_8).use { reader ->
                    val b = CharArray(8192)
                    val body = StringBuilder()
                    while(true) {
                        val n = reader.read(b)
                        if(n < 0) break
                        require(body.length + n <= b.size)
                        body.append(b,0,n)
                    }
                    JSONObject(body.toString())
                }
                require(data.getInt("protocol") == 1 && data.getString("origin") == server.origin)
                val name = data.getString("school").trim()
                val npsn = if (data.isNull("npsn")) "" else data.getString("npsn")
                require(name.length in 1..160 && name.none { it.isISOControl() || Character.getType(it) == Character.FORMAT.toInt() })
                require(npsn.length <= 32 && npsn.all { it.isLetterOrDigit() || it == '-' })
                return School(server,name,npsn,data.getInt("minimum"),data.getBoolean("managed"))
            } finally { connection.disconnect() }
        }
    }
}
