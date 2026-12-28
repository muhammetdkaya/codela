#!/usr/bin/env bash
# Panel ve Merkez kabul testlerinin hepsi, tools/yerel/kur.sh ile kurulan mağazada. Yalnız geçmeyeni ayrıntılı yazar.
#   tools/yerel/testler.sh            hepsi (yaklaşık 5 dakika)
#   tools/yerel/testler.sh history    adında bu geçenler
set -uo pipefail
REPO=$(cd "$(dirname "$0")/../.." && pwd); YER=${YER:-/tmp/codela-yerel}; cd "$REPO"; kalan=0
kos() {
	local cikti; cikti=$("$YER/wp" eval-file "$@" 2>&1) && grep -q '^Success' <<<"$cikti" && { echo "geçti  $(basename "$1")"; return; }
	kalan=$((kalan + 1)); echo "KALDI  $(basename "$1")"; tail -5 <<<"$cikti" | cut -c1-600
}
for test in tools/test-store-app-*wordpress.php; do [[ $test == *"${1:-}"* ]] && kos "$test" magaza; done
for test in tools/test-checkout-delivery-wordpress.php tools/test-merkez-outside-wordpress.php; do [[ $test == *"${1:-}"* ]] && kos "$test"; done
for test in tools/test-merkez-wordpress.php tools/test-merkez-link-wordpress.php; do [[ $test == *"${1:-}"* ]] && kos "$test" yonetici; done
echo "Kalan test: $kalan"; exit $((kalan > 0))
