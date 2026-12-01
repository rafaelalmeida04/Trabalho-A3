#!/usr/bin/env bash
# Monta a pasta do Minos para Windows a partir do PHP Desktop extraído.
# Uso: packaging/build.sh <pasta_phpdesktop_extraido> <pasta_saida>
set -euo pipefail

SRC="$1"
OUT="$2"
REPO="$(cd "$(dirname "$0")/.." && pwd)"

EXE=$(find "$SRC" -maxdepth 3 -iname 'phpdesktop-chrome.exe' | head -1)
if [[ -z "$EXE" ]]; then
  echo "phpdesktop-chrome.exe não encontrado em $SRC"; find "$SRC" -maxdepth 3 | head -50; exit 1
fi
BASE_PD="$(dirname "$EXE")"
echo "PHP Desktop em: $BASE_PD"
ls "$BASE_PD"

rm -rf "$OUT"
mkdir -p "$(dirname "$OUT")"
cp -r "$BASE_PD" "$OUT"
mv "$OUT/phpdesktop-chrome.exe" "$OUT/Minos.exe"

# Aplicação
rm -rf "$OUT/www"
mkdir -p "$OUT/www"
(cd "$REPO" && tar --exclude=./.git --exclude=./.github --exclude=./dist --exclude=./tests \
    --exclude=./packaging --exclude=./Dockerfile --exclude=./docker-compose.yml -cf - .) | (cd "$OUT/www" && tar -xf -)
mkdir -p "$OUT/www/data"
rm -f "$OUT/www/data/"*.db
touch "$OUT/www/data/.desktop"   # ativa o modo SQLite local

# Ícone e janela
cp "$REPO/packaging/minos.ico" "$OUT/minos.ico"
jq '.main_window.title = "Minos"
    | .main_window.icon = "minos.ico"
    | .main_window.default_size = [1280, 800]
    | .main_window.start_maximized = true
    | .debugging.show_console = false
    | .debugging.subprocess_show_console = false
    | .debugging.log_level = "ERROR"
    | .debugging.log_file = ""
    | .chrome.context_menu.view_source = false
    | .chrome.context_menu.devtools = false' "$OUT/settings.json" > "$OUT/settings.tmp"
mv "$OUT/settings.tmp" "$OUT/settings.json"
echo "settings.json:"; cat "$OUT/settings.json"

# Extensões do PHP necessárias
INI="$OUT/php/php.ini"
for ext in pdo_sqlite sqlite3 mbstring; do
  if grep -Eq "^\s*extension\s*=\s*\"?(php_)?${ext}(\.dll)?\"?\s*$" "$INI"; then
    echo "extensão $ext já ativa"
  elif grep -Eq "^\s*;\s*extension\s*=\s*\"?(php_)?${ext}(\.dll)?\"?\s*$" "$INI"; then
    sed -i -E "s/^\s*;\s*extension\s*=\s*\"?(php_)?${ext}(\.dll)?\"?\s*$/extension=${ext}/" "$INI"
    echo "extensão $ext ativada"
  elif [[ -f "$OUT/php/ext/php_${ext}.dll" ]]; then
    echo "extension=${ext}" >> "$INI"
    echo "extensão $ext adicionada"
  else
    echo "aviso: php_${ext}.dll não existe (pode estar embutida no PHP)"
  fi
done
# Desativa extensões listadas no php.ini cujas DLLs não vêm no pacote (evita avisos na inicialização)
while IFS= read -r linha; do
  dll=$(sed -E 's/^\s*extension\s*=\s*"?([^"]+)"?\s*$/\1/' <<<"$linha" | tr -d '\r')
  [[ "$dll" == *.dll ]] || dll="php_${dll}.dll"
  if [[ ! -f "$OUT/php/ext/$dll" ]]; then
    sed -i "s|^${linha}\$|;${linha}  ; desativada: DLL ausente|" "$INI"
    echo "extensão desativada (DLL ausente): $dll"
  fi
done < <(grep -E '^\s*extension\s*=' "$INI" | tr -d '\r')
grep -nE '^\s*(extension|extension_dir)\s*=' "$INI" || true

cat > "$OUT/LEIA-ME.txt" <<'EOF'
MINOS - Gestão de empréstimos de materiais
==========================================

Como usar:
  1. Extraia esta pasta inteira (não rode de dentro do .zip).
  2. Dê dois cliques em Minos.exe.
  3. Na primeira vez, crie o administrador. Marque "dados de demonstração"
     se quiser testar com exemplos (senha das contas de exemplo: minos123).

Seus dados ficam em www\data\minos.db. Para fazer backup, copie esse arquivo.
Para usar em rede com vários computadores, use a versão web (PHP + MySQL):
https://github.com/PedrinU/Minos
EOF

echo "Pasta montada em $OUT"
