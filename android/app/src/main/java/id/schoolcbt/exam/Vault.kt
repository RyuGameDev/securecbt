package id.schoolcbt.exam

import android.content.Context
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import org.json.JSONArray
import org.json.JSONObject
import java.security.KeyPairGenerator
import java.security.KeyStore
import java.security.Signature
import java.security.spec.ECGenParameterSpec
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

/** Kunci tanda tangan per tantangan. Kunci antrean terpisah dan tidak dapat diekspor. */
class Vault(context: Context, private val server: ServerAddress) : SessionStorage {
    private val prefs = context.getSharedPreferences("cbt_pending_v1", Context.MODE_PRIVATE)
    private val keychain = KeyStore.getInstance("AndroidKeyStore").apply { load(null) }
    private val prefix = "cbt.sign."
    private val dataKey = "cbt.pending.v1"
    private val storageName = Protocol.digest(server.origin.toByteArray())

    @Synchronized
    fun provision(id: String, challenge: String, kind: String): JSONObject {
        require(Protocol.validId(id) && kind in setOf("attested","supervised"))
        val alias = prefix + id
        val bytes = Base64.decode(challenge, Base64.NO_WRAP)
        require(bytes.size == 32)
        val spec = KeyGenParameterSpec.Builder(alias,KeyProperties.PURPOSE_SIGN or KeyProperties.PURPOSE_VERIFY)
            .setAlgorithmParameterSpec(ECGenParameterSpec("secp256r1"))
            .setDigests(KeyProperties.DIGEST_SHA256)
            .setUserAuthenticationRequired(false)
        if (kind == "attested") spec.setAttestationChallenge(bytes)
        val keyPair = KeyPairGenerator.getInstance(KeyProperties.KEY_ALGORITHM_EC,"AndroidKeyStore").run {
            initialize(spec.build())
            generateKeyPair()
        }
        val certificates = JSONArray()
        if (kind == "attested") {
            val path = requireNotNull(keychain.getCertificateChain(alias))
            require(path.size in 2..8)
            path.forEach { certificates.put(encode(it.encoded)) }
        }
        return JSONObject().put("id",id).put("public_key",encode(keyPair.public.encoded))
            .put("signature",sign(id,bytes)).put("version",BuildConfig.VERSION_CODE)
            .put("certificate_chain",certificates)
    }

    @Synchronized
    override fun sign(id: String, value: ByteArray): String {
        require(Protocol.validId(id))
        val entry = keychain.getEntry(prefix+id,null) as KeyStore.PrivateKeyEntry
        val signature = Signature.getInstance("SHA256withECDSA")
        signature.initSign(entry.privateKey)
        signature.update(value)
        return encode(signature.sign())
    }

    @Synchronized
    override fun discard(id: String) {
        if (Protocol.validId(id) && keychain.containsAlias(prefix + id)) keychain.deleteEntry(prefix + id)
    }

    private fun storageKey(): SecretKey {
        val existing = keychain.getKey(dataKey,null)
        if (existing != null) return existing as SecretKey
        return KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES,"AndroidKeyStore").run {
            init(KeyGenParameterSpec.Builder(dataKey,KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
                .setBlockModes(KeyProperties.BLOCK_MODE_GCM).setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
                .setKeySize(256).build())
            generateKey()
        }
    }

    private fun encode(bytes: ByteArray) = Base64.encodeToString(bytes,Base64.NO_WRAP)
    private fun cipher() = Cipher.getInstance("AES/GCM/NoPadding")
    @Synchronized
    override fun save(state: JSONObject) {
        val cipher = cipher().apply {
            init(Cipher.ENCRYPT_MODE,storageKey())
            updateAAD(server.origin.toByteArray())
        }
        val output = cipher.doFinal(state.toString().toByteArray())
        check(prefs.edit().putString(storageName,encode(cipher.iv) + "." + encode(output)).commit())
    }
    @Synchronized
    override fun restore(): JSONObject {
        val stored = prefs.getString(storageName,null) ?: return JSONObject()
        val parts = stored.split('.')
        require(parts.size == 2)
        val cipher = cipher().apply {
            init(Cipher.DECRYPT_MODE,storageKey(),GCMParameterSpec(128,Base64.decode(parts[0],Base64.NO_WRAP)))
            updateAAD(server.origin.toByteArray())
        }
        return JSONObject(String(cipher.doFinal(Base64.decode(parts[1],Base64.NO_WRAP)),Charsets.UTF_8))
    }
    @Synchronized
    override fun clear(id: String) {
        discard(id)
        check(prefs.edit().remove(storageName).commit())
    }
}
