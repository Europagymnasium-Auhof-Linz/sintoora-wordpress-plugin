#!/usr/bin/env bash
# Prüft das Plugin im Repository (läuft auf GitHub bei jeder Änderung, geht auch lokal: bash .github/pruefen.sh).
# Braucht nur bash, git, grep, tar und node. Prüft alles und meldet am Ende, ob etwas fehlgeschlagen ist.
set -uo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.." || exit 1
fehler=0
gut() { echo "OK      $*"; }
schlecht() { echo "FEHLER  $*"; [ -z "${GITHUB_ACTIONS:-}" ] || echo "::error::$*"; fehler=1; }

# --- Hauptdatei des Plugins ---
haupt=$(grep -lE '^ \* Plugin Name:' ./*.php)
if [ -z "$haupt" ] || [ "$(wc -l <<<"$haupt")" -ne 1 ]; then schlecht "Genau eine Datei mit „Plugin Name:“ erwartet, gefunden: ${haupt:-keine}"; exit 1; fi
haupt=${haupt#./}; ordner=${haupt%.php}

# --- Versionsnummern stimmen überein ---
kopf=$(sed -nE 's/^ \* Version:[[:space:]]+([^[:space:]]+)[[:space:]]*$/\1/p' "$haupt")
konstante=$(grep -oE "_VERSION('[[:space:]]*,|[[:space:]]*=)[[:space:]]*'[^']+'" "$haupt" | head -1 | sed -E "s/.*'([^']+)'\$/\1/")
stabil=$(sed -nE 's/^Stable tag:[[:space:]]+([^[:space:]]+)[[:space:]]*$/\1/p' readme.txt)
if [[ "$kopf" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] && [ "$kopf" = "$konstante" ] && [ "$kopf" = "$stabil" ]; then gut "Version überall $kopf"
else schlecht "Versionen verschieden: Plugin-Kopf „$kopf“, Konstante „$konstante“, readme.txt „$stabil“"; fi
if grep -qF "= $kopf =" readme.txt; then gut "readme.txt beschreibt $kopf"; else schlecht "readme.txt: Eintrag „= $kopf =“ fehlt"; fi
if [ -f CHANGELOG.md ]; then if grep -qF "## $kopf " CHANGELOG.md; then gut "CHANGELOG.md beschreibt $kopf"; else schlecht "CHANGELOG.md: Abschnitt „## $kopf“ fehlt"; fi; fi
if [ "${GITHUB_REF_TYPE:-}" = tag ]; then if [ "${GITHUB_REF_NAME:-}" = "v$kopf" ]; then gut "Tag passt zur Version"; else schlecht "Tag „${GITHUB_REF_NAME:-}“ passt nicht zur Version $kopf"; fi; fi

# --- Keine Geheimnisse, keine internen Adressen ---
# Kalender-Links mit Token, UUIDs, private Schlüssel, Zugangsschlüssel von GitHub/AWS, Netzwerkadressen, Benutzerordner.
muster='screen\?t=[0-9A-Fa-f]{8}-|\b[0-9A-Fa-f]{8}(-[0-9A-Fa-f]{4}){3}-[0-9A-Fa-f]{12}\b|BEGIN [A-Z ]*PRIVATE KEY|\bgh[pousr]_[A-Za-z0-9]{36}|github_pat_[A-Za-z0-9_]{30}|\bAKIA[0-9A-Z]{16}\b|\b192\.168\.[0-9]+\.[0-9]+\b|\b10\.[0-9]+\.[0-9]+\.[0-9]+\b|[A-Za-z]:[\\/]Users[\\/]'
treffer=$(git grep -nIE --untracked "$muster" -- . | cut -d: -f1,2); ende=${PIPESTATUS[0]}
# Nur Datei und Zeile ausgeben: Das Protokoll ist öffentlich.
if [ -n "$treffer" ]; then schlecht "Mögliches Geheimnis oder interne Adresse in: $(tr '\n' ' ' <<<"$treffer")"
elif [ "$ende" -gt 1 ]; then schlecht "Suche nach Geheimnissen ist fehlgeschlagen"
else gut "Keine Geheimnisse gefunden"; fi
if [ "$ordner" = sintoora-kalender ]; then
	if grep -qE '^const SINTOORA_KALENDER_STANDARD_QUELLEN = array\(\);' "$haupt"; then gut "Voreinstellung der Kalender-Links ist leer"; else schlecht "SINTOORA_KALENDER_STANDARD_QUELLEN muss leer sein"; fi
fi

# --- JavaScript: Dateien und in PHP eingebettete Skripte (<<<'…JS') ---
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
zahl=0
while IFS= read -r -d '' f; do
	zahl=$((zahl + 1)); node --check "$f" 2>"$tmp/meldung" || schlecht "JavaScript-Fehler in $f: $(head -5 "$tmp/meldung" | tr '\n' ' ')"
done < <(find . \( -name '*.js' -o -name '*.mjs' \) -not -path './.git/*' -print0)
while IFS= read -r f; do
	zahl=$((zahl + 1)); awk "/<<<'[A-Z]*JS'/{an=1;name=\$0;sub(/.*<<<'/,\"\",name);sub(/'.*/,\"\",name);next} an&&index(\$0,name)==1{an=0} an" "$f" >"$tmp/eingebettet.js"
	[ -s "$tmp/eingebettet.js" ] || schlecht "Eingebettetes Skript in $f nicht gefunden"
	node --check "$tmp/eingebettet.js" 2>"$tmp/meldung" || schlecht "JavaScript-Fehler im Skript in $f: $(head -5 "$tmp/meldung" | tr '\n' ' ')"
done < <(grep -rlE "<<<'[A-Z]*JS'" --include='*.php' .)
echo "        $zahl Skripte geprüft"

# --- Paket, das WordPress beim Update bekommt: Plugin drin, Entwicklerdateien nicht ---
inhalt=$(git archive --format=tar HEAD | tar -tf -) || schlecht "Paket lässt sich nicht bauen"
grep -qxF "$haupt" <<<"$inhalt" || schlecht "Paket enthält $haupt nicht"
zuviel=$(grep -E '^(tests/|\.git|ENTWICKLUNG\.md|README\.md|CHANGELOG\.md)|\.(zip|sql|log|env|bak)$' <<<"$inhalt")
if [ -z "$zuviel" ]; then gut "Paket enthält $(grep -vc '/$' <<<"$inhalt") Dateien, keine Entwicklerdateien"; else schlecht "Gehört nicht ins Paket: $(tr '\n' ' ' <<<"$zuviel")"; fi

[ "$fehler" -eq 0 ] && echo "Alles in Ordnung." || echo "Mindestens eine Prüfung ist fehlgeschlagen."
exit "$fehler"
