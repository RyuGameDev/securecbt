package id.schoolcbt.exam

import android.app.AlertDialog
import android.app.admin.DevicePolicyManager
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.content.res.Configuration
import androidx.core.net.toUri
import androidx.core.content.edit
import android.os.Build
import android.os.Bundle
import android.view.MotionEvent
import android.view.View
import android.view.WindowManager
import android.webkit.CookieManager
import android.webkit.WebStorage
import android.widget.Button
import android.widget.EditText
import android.widget.FrameLayout
import android.widget.TextView
import android.widget.Toast
import androidx.activity.ComponentActivity
import androidx.activity.OnBackPressedCallback
import androidx.core.content.ContextCompat
import androidx.core.view.ViewCompat
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.core.view.WindowInsetsControllerCompat
import androidx.lifecycle.DefaultLifecycleObserver
import androidx.lifecycle.LifecycleOwner
import androidx.lifecycle.ProcessLifecycleOwner
import androidx.webkit.WebViewFeature
import com.journeyapps.barcodescanner.ScanContract
import com.journeyapps.barcodescanner.ScanOptions
import java.util.concurrent.Executors

class MainActivity : ComponentActivity() {
    private val worker = Executors.newSingleThreadExecutor()
    private lateinit var address: EditText
    private lateinit var status: TextView
    private lateinit var cover: View
    private lateinit var setup: View
    private var web: ExamWebView? = null
    private var session: ExamSession? = null
    private var restricted = false
    private var managedLock = false
    private var resumed = false
    private var failed = false
    private var checking = false
    private var initialActivation = false
    private val active get() = session?.active == true
    private val prefs by lazy { getSharedPreferences("server", MODE_PRIVATE) }
    private val processObserver = object : DefaultLifecycleObserver {
        override fun onStop(owner: LifecycleOwner) = incident("APP_BACKGROUND")
        override fun onStart(owner: LifecycleOwner) { updateCover() }
    }
    private val receiver = object : BroadcastReceiver() {
        override fun onReceive(context: Context, intent: Intent) {
            if (intent.action == Intent.ACTION_SCREEN_OFF) incident("SCREEN_OFF")
        }
    }
    private val scanner = registerForActivityResult(ScanContract()) { result ->
        if (result.contents != null && !active) {
            address.setText(result.contents)
            inspect()
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.main)
        address = findViewById(R.id.server)
        status = findViewById(R.id.status)
        setup = findViewById(R.id.setup)
        cover = findViewById(R.id.cover)
        val container = findViewById<View>(R.id.container)
        WindowCompat.setDecorFitsSystemWindows(window,false)
        ViewCompat.setOnApplyWindowInsetsListener(container) { view, insets ->
            val edges = insets.getInsets(WindowInsetsCompat.Type.systemBars() or
                WindowInsetsCompat.Type.ime() or WindowInsetsCompat.Type.displayCutout())
            view.setPadding(edges.left,edges.top,edges.right,edges.bottom)
            insets
        }
        val check = findViewById<Button>(R.id.check)
        val scan = findViewById<Button>(R.id.scan)
        val supported = WebViewFeature.isFeatureSupported(WebViewFeature.WEB_MESSAGE_LISTENER)
        status.text = if (supported) getString(R.string.compatibility,BuildConfig.VERSION_NAME,Build.VERSION.RELEASE)
                      else getString(R.string.unsupported)
        check.isEnabled = supported
        scan.isEnabled = supported
        check.setOnClickListener { inspect() }
        scan.setOnClickListener {
            if (!checking && !active) scanner.launch(ScanOptions().setDesiredBarcodeFormats(ScanOptions.QR_CODE)
                .setBeepEnabled(false).setBarcodeImageEnabled(false).setOrientationLocked(false)
                .setPrompt(getString(R.string.prompt)))
        }
        findViewById<Button>(R.id.reload).setOnClickListener {
            failed = false
            val site = session ?: return@setOnClickListener
            // Setelah galat jaringan, WebView mungkin masih memuat halaman galat tanpa JavaScript.
            // Permintaan GET baru memeriksa ulang sesi. Antrean terenkripsi dipertahankan.
            loadSite(site)
        }
        findViewById<Button>(R.id.change).setOnClickListener { if (!active) confirmExit() }
        onBackPressedDispatcher.addCallback(this,object: OnBackPressedCallback(true) {
            override fun handleOnBackPressed() {
                when {
                    active || initialActivation -> toast(R.string.exam_active)
                    web == null -> finish()
                    else -> confirmExit()
                }
            }
        })
        ProcessLifecycleOwner.get().lifecycle.addObserver(processObserver)
        ContextCompat.registerReceiver(this,receiver,IntentFilter(Intent.ACTION_SCREEN_OFF),ContextCompat.RECEIVER_NOT_EXPORTED)
        val saved = prefs.getString("origin","").orEmpty()
        if (saved.isNotEmpty()) {
            address.setText(saved)
            if (supported) inspect(previous = true)
        }
    }

    private fun toast(resource: Int) = Toast.makeText(this,resource,Toast.LENGTH_SHORT).show()

    private fun inspect(previous: Boolean = false) {
        if (checking || active) return
        val server = runCatching { ServerAddress.parse(address.text.toString()) }.getOrNull()
        if (server == null) {
            address.error = getString(R.string.invalid)
            return
        }
        checking = true
        status.setText(R.string.checking)
        worker.execute {
            val school = runCatching { School.fetch(server) }.getOrNull()
            runOnUiThread {
                checking = false
                if (isFinishing || isDestroyed) return@runOnUiThread
                when {
                    school == null -> status.setText(R.string.unavailable)
                    school.min > BuildConfig.VERSION_CODE -> status.setText(R.string.update)
                    school.managed && !managedAllowed() -> status.setText(R.string.managed)
                    previous && prefs.getString("name","") == school.name &&
                        prefs.getString("npsn","") == school.npsn -> openSite(school)
                    else -> {
                        status.text = getString(R.string.compatibility,BuildConfig.VERSION_NAME,Build.VERSION.RELEASE)
                        AlertDialog.Builder(this).setTitle(R.string.school_confirm)
                            .setMessage(getString(R.string.school_info,school.name,school.npsn,server.origin))
                            .setNegativeButton(R.string.cancel,null)
                            .setPositiveButton(R.string.enter) { _,_ -> openSite(school) }.show()
                    }
                }
            }
        }
    }

    private fun openSite(school: School) {
        if (active || web != null) return
        try {
            val vault = Vault(this,school.server)
            val next = ExamSession(school,vault)
            next.restoreAfterStop()
            prefs.edit { putString("origin",school.server.origin).putString("name",school.name).putString("npsn",school.npsn) }
            session = next
            val browser = ExamWebView(this,next,{ toast(R.string.blocked) },::failure,::navigation)
            ExamBridge(browser,next,vault,worker,::syncRestrictions).install()
            web = browser
            findViewById<FrameLayout>(R.id.browserHost).addView(browser,
                FrameLayout.LayoutParams(FrameLayout.LayoutParams.MATCH_PARENT,FrameLayout.LayoutParams.MATCH_PARENT))
            setup.visibility = View.GONE
            syncRestrictions()
            loadSite(next)
        } catch (_: Exception) {
            status.setText(R.string.storage_error)
            if (web != null) failure(-1)
        }
    }

    private fun loadSite(next: ExamSession) {
        failed = false
        val entry = if (next.active) "/siswa/ujian/" + next.attempt else "/masuk"
        web?.loadUrl(next.school.server.origin + entry)
    }

    private fun navigation(url: String, finished: Boolean) {
        val path = url.toUri().path.orEmpty()
        if (!finished) {
            failed = false
            if (path.startsWith("/siswa/ujian/")) {
                initialActivation = true
                window.addFlags(WindowManager.LayoutParams.FLAG_SECURE)
            }
        } else if (!failed) {
            if (path == "/masuk" && active) {
                // Sesi HTTP tidak lagi diterima. Gerbang tetap memerlukan pengalihan oleh pengawas.
                if (runCatching { session?.clear() }.isFailure) {
                    failure(-1)
                    return
                }
                toast(R.string.invalid_session)
            }
            initialActivation = false
            syncRestrictions()
            notifyPending()
        }
    }

    private fun failure(status: Int) {
        failed = true
        initialActivation = false
        if (status in setOf(401,403,404,409,410,419)) {
            runCatching { session?.clear() }
            syncRestrictions()
            findViewById<TextView>(R.id.coverText).setText(R.string.invalid_session)
        } else findViewById<TextView>(R.id.coverText).setText(R.string.offline)
        updateCover()
    }

    private fun managedAllowed(): Boolean =
        getSystemService(DevicePolicyManager::class.java).isLockTaskPermitted(packageName)

    private fun syncRestrictions() {
        val bars = WindowCompat.getInsetsController(window,window.decorView)
        if (active) {
            window.addFlags(WindowManager.LayoutParams.FLAG_SECURE or WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
            if (Build.VERSION.SDK_INT >= 31) window.setHideOverlayWindows(true)
            bars.systemBarsBehavior = WindowInsetsControllerCompat.BEHAVIOR_SHOW_TRANSIENT_BARS_BY_SWIPE
            bars.hide(WindowInsetsCompat.Type.systemBars())
            if (!restricted) {
                restricted = true
                web?.clearHistory()
                if (isInMultiWindowMode) incident("MULTI_WINDOW")
                if (isInPictureInPictureMode) incident("PICTURE_IN_PICTURE")
            }
            if (session?.school?.managed == true && !managedLock && resumed && !failed) {
                if (!managedAllowed() || runCatching { startLockTask() }.isFailure) {
                    failed = true
                    findViewById<TextView>(R.id.coverText).setText(R.string.managed)
                    incident("APP_BACKGROUND")
                } else managedLock = true
            }
        } else if (!initialActivation) {
            if (managedLock) runCatching { stopLockTask() }
            managedLock = false
            if (Build.VERSION.SDK_INT >= 31) window.setHideOverlayWindows(false)
            window.clearFlags(WindowManager.LayoutParams.FLAG_SECURE or WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
            if (restricted) {
                web?.clearHistory()
                web?.clearCache(true)
            }
            restricted = false
            bars.show(WindowInsetsCompat.Type.systemBars())
        }
        updateCover()
    }

    private fun updateCover() {
        if (!::cover.isInitialized) return
        val covered = failed || active && (!resumed || isInMultiWindowMode || isInPictureInPictureMode ||
            session?.masked == true || session?.school?.managed == true && !managedLock)
        cover.visibility = if (covered) View.VISIBLE else View.GONE
        findViewById<Button>(R.id.change).visibility = if (active) View.GONE else View.VISIBLE
        web?.importantForAccessibility = if (covered) View.IMPORTANT_FOR_ACCESSIBILITY_NO_HIDE_DESCENDANTS else View.IMPORTANT_FOR_ACCESSIBILITY_AUTO
    }

    private fun incident(type: String) {
        if (!active) return
        if (runCatching { session?.signal(type) }.isFailure) {
            failed = true
            findViewById<TextView>(R.id.coverText).setText(R.string.storage_error)
        }
        updateCover()
        notifyPending()
    }

    private fun notifyPending() {
        if (active && resumed && session?.pending == true)
            web?.evaluateJavascript("window.dispatchEvent(new Event('cbt-device-state'))",null)
    }

    override fun onResume() {
        super.onResume()
        resumed = true
        web?.onResume()
        syncRestrictions()
        notifyPending()
    }

    override fun onPause() {
        resumed = false
        updateCover()
        web?.onPause()
        super.onPause()
    }

    override fun onStop() {
        if (!isChangingConfigurations) incident("APP_BACKGROUND")
        super.onStop()
    }

    override fun onUserLeaveHint() {
        incident("APP_SWITCH")
        super.onUserLeaveHint()
    }

    override fun onMultiWindowModeChanged(isInMultiWindowMode: Boolean, newConfig: Configuration) {
        super.onMultiWindowModeChanged(isInMultiWindowMode,newConfig)
        if (isInMultiWindowMode) incident("MULTI_WINDOW") else updateCover()
    }

    override fun onPictureInPictureModeChanged(isInPictureInPictureMode: Boolean, newConfig: Configuration) {
        super.onPictureInPictureModeChanged(isInPictureInPictureMode,newConfig)
        if (isInPictureInPictureMode) incident("PICTURE_IN_PICTURE") else updateCover()
    }

    override fun onWindowFocusChanged(hasFocus: Boolean) {
        super.onWindowFocusChanged(hasFocus)
        if (!hasFocus) incident("FOCUS_LOST")
        else if (active) syncRestrictions()
    }

    override fun dispatchTouchEvent(event: MotionEvent): Boolean {
        val blocked = MotionEvent.FLAG_WINDOW_IS_OBSCURED or
            if (Build.VERSION.SDK_INT >= 29) MotionEvent.FLAG_WINDOW_IS_PARTIALLY_OBSCURED else 0
        if (active && (event.flags and blocked) != 0) {
            if (event.actionMasked == MotionEvent.ACTION_DOWN) incident("OVERLAY_DETECTED")
            return true
        }
        return super.dispatchTouchEvent(event)
    }

    private fun confirmExit() {
        if (active) return
        AlertDialog.Builder(this).setMessage(R.string.exit_prompt)
            .setNegativeButton(R.string.cancel,null)
            .setPositiveButton(R.string.exit) { _,_ ->
                if (!active) {
                    runCatching { session?.clear() }
                    destroyBrowser()
                    session = null
                    prefs.edit { clear() }
                    CookieManager.getInstance().removeAllCookies { CookieManager.getInstance().flush() }
                    WebStorage.getInstance().deleteAllData()
                    failed = false
                    setup.visibility = View.VISIBLE
                    address.setText("")
                    syncRestrictions()
                }
            }.show()
    }

    private fun destroyBrowser() {
        web?.let {
            findViewById<FrameLayout>(R.id.browserHost).removeView(it)
            it.stopLoading()
            it.clearHistory()
            it.clearCache(true)
            it.destroy()
        }
        web = null
    }

    override fun onDestroy() {
        ProcessLifecycleOwner.get().lifecycle.removeObserver(processObserver)
        unregisterReceiver(receiver)
        destroyBrowser()
        worker.shutdownNow()
        super.onDestroy()
    }
}
