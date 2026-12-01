#!/usr/bin/env bash
# Teste de fumaça do Minos: instala com dados de demonstração e percorre as telas
# e fluxos principais com cada perfil. Falha se houver erro HTTP ou aviso do PHP.
# Uso: BASE=http://127.0.0.1:8000 tests/smoke.sh
set -uo pipefail

BASE="${BASE:-http://127.0.0.1:8000}"
JAR=$(mktemp)
FALHAS=0

falha() { echo "FALHOU: $*"; FALHAS=$((FALHAS + 1)); }

# GET e verifica status 200 e ausência de erros do PHP
abrir() {
  local url="$1" esperado="${2:-200}" out code body
  out=$(curl -s -b "$JAR" -c "$JAR" -w $'\n%{http_code}' "$BASE/$url")
  code="${out##*$'\n'}"; body="${out%$'\n'*}"
  if [[ "$code" != "$esperado" ]]; then falha "$url -> HTTP $code (esperado $esperado)"; return; fi
  if grep -Eq 'Fatal error|Warning:|Notice:|Deprecated:|Uncaught|Parse error' <<<"$body"; then
    grep -E -m3 'Fatal error|Warning:|Notice:|Deprecated:|Uncaught|Parse error' <<<"$body" | sed 's/<[^>]*>//g'
    falha "$url contém erro do PHP"; return
  fi
  echo "ok   GET $url ($code)"
}

token() {
  curl -s -b "$JAR" -c "$JAR" "$BASE/$1" | grep -o 'name="_csrf" value="[^"]*"' | head -1 | sed 's/.*value="//; s/"$//'
}

# POST com CSRF; espera redirecionamento 302 e imprime o Location
enviar() {
  local pagina="$1"; shift
  local t; t=$(token "$pagina")
  local resp
  resp=$(curl -s -b "$JAR" -c "$JAR" -o /tmp/minos_body -D - -X POST "$BASE/$pagina" --data-urlencode "_csrf=$t" "$@")
  local code; code=$(head -1 <<<"$resp" | awk '{print $2}')
  local loc; loc=$(grep -i '^location:' <<<"$resp" | tr -d '\r' | awk '{print $2}')
  if [[ "$code" != "302" ]]; then
    falha "POST $pagina -> HTTP $code"
    grep -o 'alert-error">[^<]*' /tmp/minos_body | head -3
    grep -E -m3 'Fatal error|Warning:|Uncaught' /tmp/minos_body | sed 's/<[^>]*>//g'
    return
  fi
  echo "ok   POST $pagina -> $loc"
  LOCATION="$loc"
}

login() {
  rm -f "$JAR"; JAR=$(mktemp)
  enviar login.php --data-urlencode "email=$1" --data-urlencode "senha=$2"
}

HOJE=$(date +%F)
PRAZO=$(date -d '+5 days' +%F)

echo "== Instalação"
abrir install.php
enviar install.php -d nome=Administrador -d email=admin@minos.local -d senha=segredo1 -d demo=on
abrir install.php 302

echo "== Administrador"
for p in index.php materiais.php "materiais.php?disp=sim&q=fur" "materiais.php?export=csv" material_form.php \
         "material_ver.php?id=1" "material_form.php?id=1" emprestimos.php emprestimo_form.php \
         "emprestimo_form.php?material_id=2" "emprestimo_ver.php?id=1" "emprestimo_ver.php?id=6" \
         movimentacoes.php "movimentacoes.php?tipo=retirada&de=2020-01-01&ate=2099-01-01" "movimentacoes.php?export=csv" \
         relatorios.php "relatorios.php?de=2020-01-01&ate=2099-12-31" "relatorios.php?export=emprestimos" \
         usuarios.php "usuarios.php?perfil=funcionario" usuario_form.php "usuario_form.php?id=2" conta.php; do
  abrir "$p"
done
for aba in ativos atrasados solicitados devolvidos encerrados todos; do abrir "emprestimos.php?aba=$aba"; done

echo "== Fluxos do estoque"
enviar material_form.php -d codigo=TST-001 -d nome="Material de teste" -d categoria=Teste -d localizacao=X1 -d quantidade_total=3
MAT_ID="${LOCATION##*id=}"
abrir "material_ver.php?id=$MAT_ID"
enviar "material_form.php?id=$MAT_ID" -d codigo=TST-001 -d nome="Material de teste" -d quantidade_total=5 -d motivo=entrada
enviar emprestimo_form.php -d material_id="$MAT_ID" -d usuario_id=1 -d quantidade=2 -d prazo="$PRAZO" -d observacao=teste
EMP_ID="${LOCATION##*id=}"
abrir "emprestimo_ver.php?id=$EMP_ID"
# não pode reduzir abaixo do emprestado
t=$(token "material_form.php?id=$MAT_ID")
RESP=$(curl -s -b "$JAR" -c "$JAR" -X POST "$BASE/material_form.php?id=$MAT_ID" --data-urlencode "_csrf=$t" \
     -d codigo=TST-001 -d nome=X -d quantidade_total=1)
if grep -q 'não pode ser menor' <<<"$RESP"; then echo "ok   bloqueio de ajuste abaixo do emprestado"
else falha "ajuste abaixo do emprestado não foi bloqueado"; fi
enviar "emprestimo_ver.php?id=$EMP_ID" -d acao=prorrogar -d novo_prazo="$(date -d '+9 days' +%F)"
enviar "emprestimo_ver.php?id=$EMP_ID" -d acao=devolver -d qtd_extraviada=1 -d obs_devolucao="uma quebrou"
abrir "emprestimo_ver.php?id=$EMP_ID"
RESP=$(curl -s -b "$JAR" "$BASE/material_ver.php?id=$MAT_ID" | tr -d '\n')
if grep -Eq 'Disponível agora</span><strong>4</strong>' <<<"$RESP"; then
  echo "ok   estoque após devolução com extravio = 4"
else falha "estoque após devolução incorreto"; fi
# tentar emprestar mais do que existe
t=$(token emprestimo_form.php)
RESP=$(curl -s -b "$JAR" -c "$JAR" -X POST "$BASE/emprestimo_form.php" --data-urlencode "_csrf=$t" \
     -d material_id="$MAT_ID" -d usuario_id=1 -d quantidade=99 -d prazo="$PRAZO")
if grep -q 'Quantidade indisponível' <<<"$RESP"; then
  echo "ok   bloqueio de empréstimo acima do disponível"
else falha "empréstimo acima do disponível não foi bloqueado"; fi
enviar usuario_form.php -d nome="Novo Usuário" -d email=novo@minos.local -d perfil=funcionario -d setor=TI -d senha=abcdef

echo "== Funcionário"
login funcionario@minos.local minos123
for p in index.php materiais.php emprestimos.php emprestimo_form.php conta.php "emprestimos.php?aba=todos"; do abrir "$p"; done
abrir usuarios.php 403
abrir relatorios.php 403
abrir movimentacoes.php 403
enviar emprestimo_form.php -d material_id=1 -d quantidade=1 -d prazo="$PRAZO" -d observacao="pedido de teste"
SOL_ID="${LOCATION##*id=}"
abrir "emprestimo_ver.php?id=$SOL_ID"

echo "== Estoque aprova"
login estoque@minos.local minos123
abrir index.php
enviar "emprestimo_ver.php?id=$SOL_ID" -d acao=aprovar -d prazo="$PRAZO"
abrir "emprestimo_ver.php?id=$SOL_ID"
abrir usuarios.php 403

echo "== Gestor"
login gestor@minos.local minos123
for p in index.php relatorios.php movimentacoes.php emprestimos.php; do abrir "$p"; done
abrir material_form.php 403

echo "== Login inválido"
rm -f "$JAR"; JAR=$(mktemp)
t=$(token login.php)
RESP=$(curl -s -b "$JAR" -c "$JAR" -X POST "$BASE/login.php" --data-urlencode "_csrf=$t" -d email=x@y.z -d senha=errada)
if grep -q 'incorretos' <<<"$RESP"; then
  echo "ok   login inválido recusado"; else falha "login inválido não foi recusado"; fi

echo
if [[ $FALHAS -gt 0 ]]; then echo "$FALHAS falha(s)."; exit 1; fi
echo "Todos os testes passaram."
