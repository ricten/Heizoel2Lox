#!/bin/bash
# $1 Temp-Name, $2 Plugin-Name, $3 Ordner, $4 Version, $5 LBHOMEDIR
# PHP-Pruefung: Das Plugin braucht PHP 7.4 oder neuer (Kommandozeile fuer den Dienst, Apache fuer die Weboberflaeche) mit curl und openssl.
# Exit 2 bricht die Installation bzw. das Update ab (Exit 1 wuerde nur warnen); die Meldung steht im Installationslog.
HZL_MODS="${HZL_APACHE_MODS:-/etc/apache2/mods-enabled}"
hzl_phpbin="$(command -v php 2>/dev/null || echo /usr/bin/php)"
hzl_id="$("$hzl_phpbin" -r 'echo PHP_VERSION_ID;' 2>/dev/null)"
hzl_ver="$("$hzl_phpbin" -r 'echo PHP_VERSION;' 2>/dev/null)"
hzl_fehler=""
if ! [ "${hzl_id:-0}" -ge 70400 ] 2>/dev/null; then
  if [ -n "$hzl_ver" ]; then
    hzl_fehler="Auf der Kommandozeile laeuft PHP $hzl_ver."
  else
    hzl_fehler="Auf der Kommandozeile ist kein PHP verfuegbar."
  fi
fi
# die Erweiterungen curl (Preisabfrage) und openssl (HTTPS) muessen geladen sein
if [ -n "$hzl_ver" ]; then
  for hzl_e in curl openssl; do
    "$hzl_phpbin" -r "exit(extension_loaded('$hzl_e') ? 0 : 1);" >/dev/null 2>&1 || hzl_fehler="$hzl_fehler Die PHP-Erweiterung $hzl_e fehlt."
  done
fi
for hzl_m in "$HZL_MODS"/php*.load; do
  [ -e "$hzl_m" ] || continue
  hzl_w="$(basename "$hzl_m" .load)"
  hzl_w="${hzl_w#php}"
  case "$hzl_w" in [0-9]*.[0-9]*) ;; *) continue ;; esac
  if [ $(( ${hzl_w%%.*} * 100 + ${hzl_w#*.} )) -lt 704 ]; then
    hzl_fehler="$hzl_fehler Der Webserver (Apache) nutzt PHP $hzl_w."
  fi
done
if [ -n "$hzl_fehler" ]; then
  echo "FEHLER: Dieses Plugin braucht PHP 7.4 oder neuer mit den Erweiterungen curl und openssl. $hzl_fehler"
  echo "Das Plugin wurde NICHT installiert. Auf Debian 11 und 12 liefert LoxBerry 4.0 PHP 7.4, auf Debian 13 (Trixie) PHP 8.4; ältere Systeme (Debian 10) haben nur PHP 7.3."
  echo "Anleitung zum Upgrade der Debian-Version: https://wiki.loxberry.de/installation_von_loxberry/upgrade_distribution/start"
  exit 2
fi
"$5/bin/plugins/$3/stop.sh"
mkdir -p "/tmp/$1_upgrade/config" "/tmp/$1_upgrade/data"
cp -p -r "$5/config/plugins/$3/." "/tmp/$1_upgrade/config/"
cp -p -r "$5/data/plugins/$3/."   "/tmp/$1_upgrade/data/" 2>/dev/null
exit 0
