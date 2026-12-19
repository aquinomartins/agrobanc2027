# Agrobanc para Android

O APK instala o ícone Agrobanc em aparelhos com Android 6 ou superior. Ao tocar nele, o navegador padrão abre a feira em https://www.agrobanc.com.br/ com suporte a Custom Tabs nos navegadores compatíveis. A conta, a câmera, os pedidos e os pagamentos continuam sob os controles do site e do navegador. A feira precisa de internet.

## Gerar o instalador

Use Linux com JDK, zip, SDK Platform 35 e Android SDK Build Tools 35.0.0. Mantenha a chave de assinatura em local privado e com backup. Atualizações instaladas sobre a mesma aplicação precisam usar o mesmo pacote, a mesma chave e um versionCode superior.

```bash
export ANDROID_JAR="$ANDROID_SDK_ROOT/platforms/android-35/android.jar"
export BUILD_TOOLS="$ANDROID_SDK_ROOT/build-tools/35.0.0"
export KEYSTORE=/caminho/privado/agrobanc.p12
export KEY_ALIAS=agrobanc
./android/gerar-apk.sh Agrobanc.apk
```

O script solicita a senha para assinar e verifica o APK. Os arquivos de compilação ficam fora da hospedagem. Não há migração SQL.

## Conferir no celular

1. Abra o arquivo APK no Android e toque em Instalar. Se o Android pedir, permita a instalação por essa origem.
2. Toque em Agrobanc e confira o domínio da feira. Abra uma oferta e volte à feira.
3. Entre na conta, feche a aba e toque no ícone novamente. Confira a conta enquanto a sessão do site estiver válida no mesmo perfil do navegador.
4. Para remover o aplicativo, mantenha o ícone pressionado e escolha Desinstalar. Para encerrar a sessão no navegador, use Sair na conta.
