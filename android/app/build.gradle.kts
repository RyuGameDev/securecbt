plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
}

val signingFile = providers.environmentVariable("CBT_SIGNING_FILE").orNull
val qaFile = providers.environmentVariable("CBT_QA_SIGNING_FILE").orNull
android {
    namespace = "id.schoolcbt.exam"
    compileSdk = 36
    defaultConfig {
        applicationId = "id.schoolcbt.exam"
        minSdk = 26
        targetSdk = 36
        versionCode = 1
        versionName = "1.0.0"
        testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"
    }
    signingConfigs {
        if (!qaFile.isNullOrBlank()) {
            create("internalTesting") {
                storeFile = file(qaFile)
                storePassword = providers.environmentVariable("CBT_QA_PASSWORD").get()
                keyAlias = "cbt-qa"
                keyPassword = storePassword
                enableV2Signing = true
                enableV3Signing = true
            }
        }
        if (!signingFile.isNullOrBlank()) {
            create("schoolRelease") {
                storeFile = file(signingFile)
                storePassword = providers.environmentVariable("CBT_SIGNING_STORE_PASSWORD").get()
                keyAlias = providers.environmentVariable("CBT_SIGNING_ALIAS").get()
                keyPassword = providers.environmentVariable("CBT_SIGNING_KEY_PASSWORD").get()
                enableV2Signing = true
                enableV3Signing = true
            }
        }
    }
    buildTypes {
        debug {
            applicationIdSuffix = ".debug"
            versionNameSuffix = "-uji"
            resValue("string", "app_label", "Peramban Ujian · Uji")
        }
        release {
            isDebuggable = false
            isMinifyEnabled = true
            isShrinkResources = true
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
            resValue("string", "app_label", "Peramban Ujian")
            if (!signingFile.isNullOrBlank()) signingConfig = signingConfigs.getByName("schoolRelease")
        }
        create("qa") {
            initWith(getByName("release"))
            matchingFallbacks += listOf("release")
            applicationIdSuffix = ".qa"
            versionNameSuffix = "-qa"
            resValue("string", "app_label", "Peramban Ujian · QA")
            // Jangan gunakan kredensial rilis sekolah untuk artefak pengujian.
            signingConfig = if (qaFile.isNullOrBlank()) null else signingConfigs.getByName("internalTesting")
        }
    }
    buildFeatures { buildConfig = true }
    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
    lint { abortOnError = true }
}
kotlin { jvmToolchain(17) }

dependencies {
    implementation("androidx.core:core-ktx:1.17.0")
    implementation("androidx.activity:activity-ktx:1.11.0")
    implementation("androidx.webkit:webkit:1.15.0")
    implementation("androidx.lifecycle:lifecycle-process:2.9.4")
    implementation("com.journeyapps:zxing-android-embedded:4.3.0")
    implementation("com.google.zxing:core:3.5.4")
    testImplementation("junit:junit:4.13.2")
    testImplementation("org.json:json:20250517")
    androidTestImplementation("androidx.test.ext:junit:1.3.0")
    androidTestImplementation("androidx.test:runner:1.7.0")
}
