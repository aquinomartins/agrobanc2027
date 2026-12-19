#!/usr/bin/env bash
set -euo pipefail

: "${ANDROID_JAR:?Informe o caminho para platforms/android-35/android.jar}"
: "${BUILD_TOOLS:?Informe o diretório de build-tools 35.0.0}"
: "${KEYSTORE:?Informe o arquivo privado de assinatura}"
: "${KEY_ALIAS:?Informe o alias da chave}"
: "${1:?Informe o arquivo APK de saída}"
raiz=$(cd "$(dirname "$0")" && pwd)
saida=$1
trabalho=$(mktemp -d)
trap 'rm -rf "$trabalho"' EXIT
mkdir "$trabalho/classes" "$trabalho/dex"

"$BUILD_TOOLS/aapt2" compile --dir "$raiz/res" -o "$trabalho/recursos.zip"
"$BUILD_TOOLS/aapt2" link -I "$ANDROID_JAR" --manifest "$raiz/AndroidManifest.xml" \
    -o "$trabalho/base.apk" "$trabalho/recursos.zip"
"${JAVAC:-javac}" -encoding UTF-8 -source 8 -target 8 -bootclasspath "$ANDROID_JAR:$BUILD_TOOLS/core-lambda-stubs.jar" \
    -d "$trabalho/classes" "$raiz/src/br/com/agrobanc/feira/FeiraActivity.java"
(cd "$trabalho/classes" && zip -q -r "$trabalho/classes.jar" .)
"$BUILD_TOOLS/d8" --release --min-api 23 --lib "$ANDROID_JAR" \
    --output "$trabalho/dex" "$trabalho/classes.jar"
(cd "$trabalho/dex" && zip -q "$trabalho/base.apk" classes.dex)
"$BUILD_TOOLS/zipalign" -f 4 "$trabalho/base.apk" "$trabalho/alinhado.apk"
# Sem variável de senha, o apksigner solicita o segredo no terminal.
senha=()
if [[ -n ${AGROBANC_STORE_PASS:-} ]]; then senha=(--ks-pass env:AGROBANC_STORE_PASS); fi
"$BUILD_TOOLS/apksigner" sign --ks "$KEYSTORE" --ks-key-alias "$KEY_ALIAS" \
    "${senha[@]}" --v4-signing-enabled false --out "$trabalho/assinado.apk" "$trabalho/alinhado.apk"
"$BUILD_TOOLS/apksigner" verify --verbose "$trabalho/assinado.apk"
"$BUILD_TOOLS/zipalign" -c 4 "$trabalho/assinado.apk"
cp "$trabalho/assinado.apk" "$saida"
