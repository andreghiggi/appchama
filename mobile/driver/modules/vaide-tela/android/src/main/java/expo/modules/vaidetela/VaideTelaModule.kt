package expo.modules.vaidetela

import android.app.Activity
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.os.PowerManager
import android.provider.Settings
import android.view.WindowManager
import expo.modules.kotlin.modules.Module
import expo.modules.kotlin.modules.ModuleDefinition

/**
 * Corrida nova abre por cima de outros apps (Waze, Maps...) e com a tela bloqueada.
 * O Android so deixa um app em segundo plano abrir a propria tela se o motorista liberar
 * "Sobrepor a outros apps" (SYSTEM_ALERT_WINDOW).
 */
class VaideTelaModule : Module() {
  private val ctx: Context?
    get() = appContext.reactContext?.applicationContext

  override fun definition() = ModuleDefinition {
    Name("VaideTela")

    Function("podeSobrepor") {
      val c = ctx ?: return@Function false
      if (Build.VERSION.SDK_INT < Build.VERSION_CODES.M) true else Settings.canDrawOverlays(c)
    }

    Function("abrirPermissaoSobrepor") {
      val c = ctx ?: return@Function false
      try {
        val i = Intent(Settings.ACTION_MANAGE_OVERLAY_PERMISSION, Uri.parse("package:" + c.packageName))
        i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
        c.startActivity(i)
        true
      } catch (e: Exception) {
        false
      }
    }

    Function("semEconomiaBateria") {
      val c = ctx ?: return@Function true
      if (Build.VERSION.SDK_INT < Build.VERSION_CODES.M) return@Function true
      val pm = c.getSystemService(Context.POWER_SERVICE) as PowerManager
      pm.isIgnoringBatteryOptimizations(c.packageName)
    }

    Function("abrirAjusteBateria") {
      val c = ctx ?: return@Function false
      try {
        val i = Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS)
        i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
        c.startActivity(i)
        true
      } catch (e: Exception) {
        false
      }
    }

    // Traz o app para a frente (por cima do que estiver aberto) e acende a tela, inclusive bloqueada.
    Function("trazerParaFrente") {
      val c = ctx ?: return@Function false
      appContext.currentActivity?.let { a -> a.runOnUiThread { telaBloqueada(a, true) } }
      val i = c.packageManager.getLaunchIntentForPackage(c.packageName) ?: return@Function false
      i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_REORDER_TO_FRONT or Intent.FLAG_ACTIVITY_SINGLE_TOP)
      try {
        c.startActivity(i)
        true
      } catch (e: Exception) {
        false
      }
    }

    // Depois de aceitar/recusar, o app volta ao normal (nao aparece mais sobre a tela bloqueada).
    Function("soltarTelaBloqueada") {
      appContext.currentActivity?.let { a -> a.runOnUiThread { telaBloqueada(a, false) } }
      true
    }
  }

  @Suppress("DEPRECATION")
  private fun telaBloqueada(a: Activity, ligar: Boolean) {
    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O_MR1) {
      a.setShowWhenLocked(ligar)
      a.setTurnScreenOn(ligar)
    } else {
      val f = WindowManager.LayoutParams.FLAG_SHOW_WHEN_LOCKED or WindowManager.LayoutParams.FLAG_TURN_SCREEN_ON
      if (ligar) a.window.addFlags(f) else a.window.clearFlags(f)
    }
    if (ligar) a.window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
    else a.window.clearFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
  }
}
