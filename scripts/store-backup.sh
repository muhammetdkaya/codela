#!/usr/bin/env bash
# P2-3. Run as the site owner. Never import into a configured installation.
set -euo pipefail
umask 077
fail() { printf '%s\n' "$*" >&2; exit 1; }
[[ $# == 3 ]] || fail 'backup SITE VAULT | unpack BACKUP NEW_DIRECTORY'
case "$1" in
  backup)
    site=$(realpath -e "$2")
    vault=$(realpath -e "$3")
    [[ -f "$site/wp-load.php" && -d "$vault" && -O "$vault" && $(stat -c %a "$vault") == 700 ]] || fail 'Site veya özel yedek dizini geçersiz.'
    [[ "$vault/" != "$site/"* ]] || fail 'Yedek dizini web kökünün dışında olmalı.'
    exec 9>"$vault/.backup.lock"
    flock -n 9 || fail 'Yedekleme zaten çalışıyor.'
    stage=$(mktemp -d "$vault/.pending.XXXXXXXX")
    trap '[[ -z "$stage" ]] || rm -rf -- "$stage"' EXIT
    # Symlinked content needs its own inventory and backup policy.
    [[ -z $(find "$site" -type l -print -quit) ]] || fail 'Sembolik bağlantı bulundu. Bağlı verileri ayrıca planlayın.'
    wp --path="$site" db export "$stage/store.sql" --single-transaction --skip-lock-tables --no-tablespaces --quiet
    [[ -s "$stage/store.sql" ]] || fail 'SQL dökümü boş.'
    tar -C "$site" --exclude='./wp-config.php' --exclude='.env*' --exclude='.git' --exclude='./wp-content/cache' -czf "$stage/site.tar.gz" .
    (cd "$stage" && sha256sum store.sql site.tar.gz > SHA256SUMS)
    destination="$vault/$(date -u +%Y%m%dT%H%M%SZ)-${stage##*.}"
    mv -T "$stage" "$destination"
    stage=''
    printf '%s\n' "$destination"
    ;;
  unpack)
    source_dir=$(realpath -e "$2")
    destination=$(realpath -m "$3")
    [[ ! -e "$destination" && ! -L "$3" && ! -e "$(dirname "$destination")/wp-config.php" ]] || fail 'Yeni, bağımsız bir dizin gerekli.'
    (cd "$source_dir" && sha256sum store.sql site.tar.gz | cmp - SHA256SUMS)
    mkdir -m 700 -- "$destination"
    tar -xzf "$source_dir/site.tar.gz" --no-same-owner -C "$destination"
    [[ -f "$destination/wp-load.php" && ! -e "$destination/wp-config.php" ]] || fail 'Yalıtılmış kurulum doğrulanamadı.'
    ;;
  *) fail 'backup veya unpack gerekli.' ;;
esac
