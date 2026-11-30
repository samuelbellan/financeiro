# App Android do Financeiro (Capacitor)

Abre `https://samu.tail036655.ts.net/financas/app` e lê as notificações dos apps de banco escolhidos.
Os avisos com "R$" vão para `POST /api/financas/notificacoes` e aparecem no app como **pendentes para conferir**.
Nada é lançado sozinho.

## Compilar

Precisa de JDK 17 e do Android SDK 34 (`platforms;android-34`, `build-tools;34.0.0`).

```powershell
cd mobile
npm install
npm run apk
```

O APK sai em `android/app/build/outputs/apk/debug/app-debug.apk`.

## Instalar e ligar no celular

1. Instale o APK (permita "instalar apps desconhecidos" para o app que abrir o arquivo).
2. Entre com **e-mail e senha**. O login com Google não funciona dentro de app (o Google bloqueia WebView).
3. No fim do painel, no cartão **Leitor de notificações**:
   - **Liberar acesso às notificações** e ative "Finanças: avisos do banco".
     No Android 13+, se a opção estiver cinza: Configurações > Apps > Finanças > ⋮ > **Permitir configurações restritas**, e tente de novo.
   - **Conectar este celular** (cria um token só deste aparelho).
   - Marque os apps de banco. Apps que mandarem aviso com "R$" aparecem sozinhos na lista.

## Como funciona

- `LeitorNotificacoes.java`: serviço do Android; filtra por app escolhido e por "R$", põe na fila.
- `Enviador.java`: manda a fila em lotes de 5; se o PC estiver fora, guarda e tenta de novo depois.
- `NotificacoesBancoPlugin.java`: ponte com a tela (`window.Capacitor.Plugins.NotificacoesBanco`).
- `Armazem.java`: configuração, fila e lista de apps vistos (fica só no celular).
