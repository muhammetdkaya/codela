#!/usr/bin/env bash
# Codela mağaza kurulum tarifi v0 (2.1 P1-2).
# Kurulu, boş bir WordPress'e WooCommerce, Codela Toolkit ve Storefront'u kurar;
# Türkçe dili, Türkiye varsayılanlarını ve başlangıç şablonunu uygular.
# Her adım önce mevcut durumu okur: yeniden çalıştırmak güvenlidir, yarıda kalan
# kurulum kaldığı yerden sürer. Hosting firmasına bağlı değildir; SSH ve WP-CLI yeter.
set -euo pipefail

usage() {
  cat <<'USAGE'
Kullanım: codela-kur.sh [seçenekler]

  --path=<klasör>            WordPress klasörü (varsayılan: bulunulan klasör)
  --toolkit-zip=<dosya>      Toolkit'i bu ZIP'ten kur (CI ve deneme için)
  --toolkit-surum=<x.y.z>    Toolkit'i GitHub'daki bu sürümden kur (varsayılan: son sürüm)
  --woocommerce-surum=<x.y.z>  WooCommerce sürümü (varsayılan: son sürüm)
  --dil=<kod|yok>            Site dili (varsayılan: tr_TR; "yok" dili değiştirmez)
  --en-fazla-adim=<sayı>     Bu çalıştırmada en fazla bu kadar şablon adımı
  --tema-degistir            Varsayılan olmayan etkin temanın yerine de Storefront'a geç
  -h, --help                 Bu yardımı göster

Çıkış kodları: 0 tamam, 1 hata, 2 yarım kaldı (aynı komutla devam edin).
WP-CLI komutu CODELA_WP ortam değişkeniyle değiştirilebilir (örnek: "wp --allow-root").
USAGE
}

WP_PATH="" TOOLKIT_ZIP="" TOOLKIT_VERSION="" WOO_VERSION="" LOCALE="tr_TR" STEP_LIMIT="" REPLACE_THEME=""
for arg in "$@"; do
  case "$arg" in
    --path=*) WP_PATH="${arg#*=}" ;;
    --toolkit-zip=*) TOOLKIT_ZIP="${arg#*=}" ;;
    --toolkit-surum=*) TOOLKIT_VERSION="${arg#*=}" ;;
    --woocommerce-surum=*) WOO_VERSION="${arg#*=}" ;;
    --dil=*) LOCALE="${arg#*=}" ;;
    --en-fazla-adim=*) STEP_LIMIT="${arg#*=}" ;;
    --tema-degistir) REPLACE_THEME="--tema-degistir" ;;
    -h|--help) usage; exit 0 ;;
    *) echo "Bilinmeyen seçenek: $arg" >&2; usage >&2; exit 1 ;;
  esac
done

read -r -a WP <<< "${CODELA_WP:-wp}"
[ -n "$WP_PATH" ] && WP+=("--path=$WP_PATH")
REPO="muhammetdkaya/codela"

say() { printf '\n== %s\n' "$*"; }
fail() { printf 'HATA: %s\n' "$*" >&2; exit 1; }
wp_run() { "${WP[@]}" "$@"; }

[[ "$STEP_LIMIT" =~ ^[0-9]*$ ]] || fail "--en-fazla-adim bir sayı olmalı."
[[ "$TOOLKIT_VERSION" =~ ^([0-9]+\.[0-9]+\.[0-9]+)?$ ]] || fail "--toolkit-surum x.y.z biçiminde olmalı."
[[ "$WOO_VERSION" =~ ^([0-9]+(\.[0-9]+){1,3})?$ ]] || fail "--woocommerce-surum geçersiz."
[[ "$LOCALE" =~ ^([a-z]{2,3}(_[A-Z]{2})?|yok)$ ]] || fail "--dil geçersiz."
command -v "${WP[0]}" >/dev/null 2>&1 || fail "WP-CLI bulunamadı. Hosting panelinizden SSH ve WP-CLI erişimini açın."

say "WordPress kontrolü"
wp_run core is-installed 2>/dev/null || fail "Bu klasörde kurulu bir WordPress yok. Önce WordPress'i kurun (hosting paneli veya wp core install)."
[ "$(wp_run eval 'echo is_multisite() ? 1 : 0;')" = "0" ] || fail "Kurulum tarifi şu anda tek site içindir."
echo "WordPress $(wp_run core version)"

if [ "$LOCALE" != "yok" ]; then
  say "Dil: $LOCALE"
  wp_run language core is-installed "$LOCALE" || wp_run language core install "$LOCALE"
  current_locale="$(wp_run option get WPLANG 2>/dev/null || true)"
  if [ -z "$current_locale" ]; then
    wp_run site switch-language "$LOCALE" 2>/dev/null || wp_run language core activate "$LOCALE"
  elif [ "$current_locale" != "$LOCALE" ]; then
    echo "Site dili $current_locale olarak seçilmiş; değiştirilmedi."
  fi
fi

say "WooCommerce"
if ! wp_run plugin is-installed woocommerce; then
  if [ -n "$WOO_VERSION" ]; then wp_run plugin install woocommerce --version="$WOO_VERSION"; else wp_run plugin install woocommerce; fi
fi
# WooCommerce creates its pages on first activation; install the language first.
if [ "$LOCALE" != "yok" ] && [ "$(wp_run option get WPLANG 2>/dev/null || true)" = "$LOCALE" ]; then
  wp_run language plugin is-installed woocommerce "$LOCALE" || wp_run language plugin install woocommerce "$LOCALE"
fi
if ! wp_run plugin is-active woocommerce; then
  wp_run plugin activate woocommerce
  # The browser-only onboarding redirect must not interrupt the next commands.
  wp_run transient delete _wc_activation_redirect >/dev/null 2>&1 || true
fi
echo "WooCommerce $(wp_run plugin get woocommerce --field=version)"

say "Codela Toolkit"
if ! wp_run plugin is-installed codela-commerce-toolkit; then
  package="$TOOLKIT_ZIP"
  if [ -z "$package" ]; then
    command -v curl >/dev/null 2>&1 || fail "Toolkit'i indirmek için curl gerekli."
    command -v sha256sum >/dev/null 2>&1 || fail "Toolkit paketini doğrulamak için sha256sum gerekli."
    version="$TOOLKIT_VERSION"
    if [ -z "$version" ]; then
      latest="$(curl -fsSIL -o /dev/null -w '%{url_effective}' "https://github.com/$REPO/releases/latest")" || fail "Toolkit'in son sürümü bulunamadı."
      version="${latest##*/v}"
      [[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || fail "Toolkit'in son sürümü okunamadı."
    fi
    tmp="$(mktemp -d)"; trap 'rm -rf "$tmp"' EXIT
    base="https://github.com/$REPO/releases/download/v$version/codela-commerce-toolkit-$version.zip"
    curl -fsSL --retry 3 -o "$tmp/codela-commerce-toolkit-$version.zip" "$base" || fail "Toolkit $version indirilemedi."
    curl -fsSL --retry 3 -o "$tmp/sum" "$base.sha256" || fail "Toolkit $version doğrulama dosyası indirilemedi."
    expected="$(awk '{print $1}' "$tmp/sum")"
    actual="$(sha256sum "$tmp/codela-commerce-toolkit-$version.zip" | awk '{print $1}')"
    [[ "$expected" =~ ^[a-f0-9]{64}$ ]] && [ "$expected" = "$actual" ] || fail "Toolkit paketi doğrulanamadı; kurulum durduruldu."
    package="$tmp/codela-commerce-toolkit-$version.zip"
  fi
  [ -f "$package" ] || fail "Toolkit paketi bulunamadı: $package"
  wp_run plugin install "$package"
fi
wp_run plugin is-active codela-commerce-toolkit || wp_run plugin activate codela-commerce-toolkit
echo "Codela Toolkit $(wp_run plugin get codela-commerce-toolkit --field=version)"
wp_run help codela kurulum >/dev/null 2>&1 || fail "Kurulu Toolkit sürümü kurulum komutunu içermiyor. Toolkit'i güncelleyin."

say "Mağaza kurulumu"
args=(codela kurulum)
[ -n "$STEP_LIMIT" ] && args+=("--en-fazla-adim=$STEP_LIMIT")
[ -n "$REPLACE_THEME" ] && args+=("$REPLACE_THEME")
for _ in 1 2 3; do
  set +e; wp_run "${args[@]}"; rc=$?; set -e
  # 3: the theme was just activated; its code loads only in a new process.
  [ "$rc" -eq 3 ] || break
done
case "$rc" in
  0) exit 0 ;;
  2|3) echo "Kurulum yarım kaldı. Aynı komutu yeniden çalıştırınca kaldığı yerden sürer."; exit 2 ;;
  *) exit 1 ;;
esac
