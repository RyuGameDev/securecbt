package id.schoolcbt.exam

import android.annotation.SuppressLint
import android.content.Context
import android.graphics.Bitmap
import android.net.http.SslError
import android.os.Message
import android.view.ActionMode
import android.view.KeyEvent
import android.view.View
import android.webkit.CookieManager
import android.webkit.GeolocationPermissions
import android.webkit.PermissionRequest
import android.webkit.SslErrorHandler
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebResourceResponse
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import java.io.ByteArrayInputStream

@SuppressLint("ViewConstructor","SetJavaScriptEnabled")
class ExamWebView(
    context: Context,
    private val session: ExamSession,
    private val onBlocked: () -> Unit,
    private val onFailure: (Int) -> Unit,
    private val onNavigation: (String,Boolean) -> Unit,
) : WebView(context) {
    private val server = session.school.server
    init {
        WebView.setWebContentsDebuggingEnabled(false)
        CookieManager.getInstance().setAcceptThirdPartyCookies(this,false)
        isLongClickable = false
        setOnLongClickListener { true }
        isSaveEnabled = false
        importantForAutofill = View.IMPORTANT_FOR_AUTOFILL_NO_EXCLUDE_DESCENDANTS
        settings.apply {
            javaScriptEnabled = true
            javaScriptCanOpenWindowsAutomatically = false
            domStorageEnabled = false
            allowContentAccess = false
            allowFileAccess = false
            @Suppress("DEPRECATION")
            allowFileAccessFromFileURLs = false
            @Suppress("DEPRECATION")
            allowUniversalAccessFromFileURLs = false
            mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW
            setSupportMultipleWindows(true)
            setGeolocationEnabled(false)
            safeBrowsingEnabled = true
            mediaPlaybackRequiresUserGesture = true
            cacheMode = WebSettings.LOAD_NO_CACHE
            builtInZoomControls = true
            displayZoomControls = false
            userAgentString += " SchoolExam/" + BuildConfig.VERSION_NAME
        }
        setDownloadListener { _,_,_,_,_ -> onBlocked() }
        webChromeClient = object: WebChromeClient() {
            override fun onPermissionRequest(request: PermissionRequest) = request.deny()
            override fun onGeolocationPermissionsShowPrompt(origin: String, callback: GeolocationPermissions.Callback) =
                callback.invoke(origin,false,false)
            override fun onCreateWindow(view: WebView, dialog: Boolean, gesture: Boolean, resultMsg: Message): Boolean = false
            override fun onShowFileChooser(view: WebView, callback: android.webkit.ValueCallback<Array<android.net.Uri>>, params: FileChooserParams): Boolean {
                callback.onReceiveValue(null)
                return true
            }
        }
        webViewClient = object: WebViewClient() {
            override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest): Boolean {
                val deny = !request.isForMainFrame || !server.allowed(request.url.toString(),true,session.attempt)
                if (deny) onBlocked()
                return deny
            }
            override fun shouldInterceptRequest(view: WebView, request: WebResourceRequest): WebResourceResponse? {
                if (request.method in listOf("GET","POST","HEAD") &&
                    server.allowed(request.url.toString(),request.isForMainFrame,session.attempt)) return null
                return WebResourceResponse("text/plain","UTF-8",403,"Blocked",emptyMap(),ByteArrayInputStream(ByteArray(0)))
            }
            override fun onReceivedSslError(view: WebView, handler: SslErrorHandler, error: SslError) {
                handler.cancel()
                onFailure(-1)
            }
            override fun onReceivedError(view: WebView, request: WebResourceRequest, error: WebResourceError) {
                if (request.isForMainFrame) onFailure(error.errorCode)
            }
            override fun onReceivedHttpError(view: WebView, request: WebResourceRequest, response: WebResourceResponse) {
                if (request.isForMainFrame) onFailure(response.statusCode)
            }
            override fun onPageStarted(view: WebView,url: String,icon: Bitmap?) {
                if (!server.allowed(url,true,session.attempt)) {
                    view.stopLoading()
                    onFailure(-1)
                } else onNavigation(url,false)
            }
            override fun onPageFinished(view: WebView,url: String) {
                if(server.allowed(url,true,session.attempt)) {
                    CookieManager.getInstance().flush()
                    onNavigation(url,true)
                }
            }
        }
    }

    override fun startActionMode(callback: ActionMode.Callback): ActionMode? =
        if(session.active) null else super.startActionMode(callback)
    override fun startActionMode(callback: ActionMode.Callback, type: Int): ActionMode? =
        if(session.active) null else super.startActionMode(callback,type)
    override fun onKeyDown(keyCode: Int, event: KeyEvent): Boolean {
        if (session.active && event.isCtrlPressed &&
            keyCode in setOf(KeyEvent.KEYCODE_C,KeyEvent.KEYCODE_V,KeyEvent.KEYCODE_X,KeyEvent.KEYCODE_P,KeyEvent.KEYCODE_S)) return true
        return super.onKeyDown(keyCode,event)
    }
}
