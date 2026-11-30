package br.samu.financas;

import android.os.Bundle;

import com.getcapacitor.BridgeActivity;

public class MainActivity extends BridgeActivity {
    @Override
    public void onCreate(Bundle savedInstanceState) {
        // Plugin local (leitor de notificações de banco); precisa ser registrado antes do super.onCreate.
        registerPlugin(NotificacoesBancoPlugin.class);
        super.onCreate(savedInstanceState);
    }
}
