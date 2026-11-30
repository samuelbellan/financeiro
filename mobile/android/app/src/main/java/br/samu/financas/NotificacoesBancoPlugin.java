package br.samu.financas;

import android.content.Context;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.provider.Settings;

import androidx.core.app.NotificationManagerCompat;

import com.getcapacitor.JSArray;
import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;

import org.json.JSONObject;

import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.HashSet;
import java.util.List;
import java.util.Locale;
import java.util.Set;

/**
 * Ponte entre a tela /financas/app (JavaScript) e o leitor nativo.
 * No JS: window.Capacitor.Plugins.NotificacoesBanco.status() etc.
 */
@CapacitorPlugin(name = "NotificacoesBanco")
public class NotificacoesBancoPlugin extends Plugin {

    @Override
    public void load() {
        Context c = getContext();
        // Primeira vez: liga os bancos conhecidos que estão instalados.
        if (!Armazem.temAppsEscolhidos(c)) {
            Set<String> ativos = new HashSet<>();
            for (String pacote : Armazem.BANCOS.keySet()) if (instalado(pacote)) ativos.add(pacote);
            Armazem.definirApps(c, ativos);
        }
        Enviador.enviar(c);
    }

    @PluginMethod
    public void status(PluginCall call) {
        Context c = getContext();
        Set<String> ativos = Armazem.apps(c);
        JSONObject vistos = Armazem.vistos(c);
        SimpleDateFormat fmt = new SimpleDateFormat("dd/MM HH:mm", new Locale("pt", "BR"));

        List<JSObject> lista = new ArrayList<>();
        for (String pacote : Armazem.pacotesConhecidos(c)) {
            boolean inst = instalado(pacote);
            JSONObject v = vistos.optJSONObject(pacote);
            // Bancos conhecidos que não estão no celular só poluem a lista.
            if (!inst && !ativos.contains(pacote) && v == null) continue;

            JSObject a = new JSObject();
            String nome = Armazem.BANCOS.get(pacote);
            if (nome == null && v != null) nome = v.optString("nome", pacote);
            a.put("pacote", pacote);
            a.put("nome", nome == null ? pacote : nome);
            a.put("ativo", ativos.contains(pacote));
            a.put("instalado", inst);
            if (v != null) a.put("visto", fmt.format(new Date(v.optLong("quando"))));
            lista.add(a);
        }
        lista.sort((x, y) -> {
            int porAtivo = Boolean.compare(y.optBoolean("ativo"), x.optBoolean("ativo"));
            return porAtivo != 0 ? porAtivo : x.optString("nome").compareToIgnoreCase(y.optString("nome"));
        });

        JSObject ret = new JSObject();
        ret.put("permitido", permitido());
        ret.put("configurado", Armazem.endpoint(c) != null && Armazem.token(c) != null);
        ret.put("pendentesEnvio", Armazem.fila(c).length());
        ret.put("ultimoErro", Armazem.ultimoErro(c));
        ret.put("apps", new JSArray(lista));
        call.resolve(ret);
    }

    @PluginMethod
    public void abrirPermissao(PluginCall call) {
        Intent i = new Intent(Settings.ACTION_NOTIFICATION_LISTENER_SETTINGS);
        i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
        getContext().startActivity(i);
        call.resolve();
    }

    @PluginMethod
    public void configurar(PluginCall call) {
        String endpoint = call.getString("endpoint");
        String token = call.getString("token");
        if (endpoint == null || token == null || !endpoint.startsWith("https://")) {
            call.reject("Endereço ou token inválido.");
            return;
        }
        Armazem.configurar(getContext(), endpoint, token);
        Enviador.enviar(getContext());
        call.resolve();
    }

    @PluginMethod
    public void definirApps(PluginCall call) {
        JSArray pacotes = call.getArray("pacotes");
        Set<String> set = new HashSet<>();
        if (pacotes != null) {
            for (int i = 0; i < pacotes.length(); i++) {
                String p = pacotes.optString(i, null);
                if (p != null && !p.isEmpty()) set.add(p);
            }
        }
        Armazem.definirApps(getContext(), set);
        call.resolve();
    }

    @PluginMethod
    public void enviarAgora(PluginCall call) {
        final Context c = getContext();
        new Thread(() -> {
            try {
                int n = Enviador.enviar(c).get();
                JSObject ret = new JSObject();
                ret.put("enviados", n);
                ret.put("pendentesEnvio", Armazem.fila(c).length());
                ret.put("ultimoErro", Armazem.ultimoErro(c));
                call.resolve(ret);
            } catch (Exception e) {
                call.reject("Falha ao enviar: " + e.getMessage());
            }
        }).start();
    }

    private boolean permitido() {
        return NotificationManagerCompat.getEnabledListenerPackages(getContext()).contains(getContext().getPackageName());
    }

    private boolean instalado(String pacote) {
        try {
            getContext().getPackageManager().getPackageInfo(pacote, 0);
            return true;
        } catch (PackageManager.NameNotFoundException e) {
            return false;
        }
    }
}
