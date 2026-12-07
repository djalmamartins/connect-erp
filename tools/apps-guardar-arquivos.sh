#!/usr/bin/env bash
# Usado pelos tools/app-*/celular.sh (ADR 0702). O Expo reescreve o tsconfig.json ao abrir o app e o
# npm reescreve o package-lock.json ao instalar; isso deixava a pasta "alterada" e parava o
# tools/testar-main.sh. Aqui guardamos os dois arquivos do repositório antes de abrir o app e
# devolvemos ao sair (Ctrl+C também), mantendo a data original do arquivo. O tools/apps/simulador.sh
# compila o app com o Expo (prebuild), que também regrava package.json e app.json: entram na lista (ADR 0763).
# Uso:  source tools/apps-guardar-arquivos.sh; guardar_arquivos_app "$root/apps/ponto"
#       trap '...; devolver_arquivos_app' EXIT

_app_guardado_dir=""
_app_guardado_copia=""

guardar_arquivos_app() {
  _app_guardado_dir="$1"
  _app_guardado_copia="$(mktemp -d)"
  local f
  for f in tsconfig.json package-lock.json package.json app.json; do
    [ -f "$_app_guardado_dir/$f" ] && cp -p "$_app_guardado_dir/$f" "$_app_guardado_copia/$f"
  done
  return 0
}

devolver_arquivos_app() {
  [ -n "$_app_guardado_copia" ] && [ -d "$_app_guardado_copia" ] || return 0
  local f
  for f in tsconfig.json package-lock.json package.json app.json; do
    if [ -f "$_app_guardado_copia/$f" ] && ! cmp -s "$_app_guardado_copia/$f" "$_app_guardado_dir/$f"; then
      cp -p "$_app_guardado_copia/$f" "$_app_guardado_dir/$f"
      printf 'Devolvido %s à versão do repositório (o Expo/npm tinha regravado).\n' "${_app_guardado_dir##*/}/$f"
    fi
  done
  rm -rf "$_app_guardado_copia"
  _app_guardado_copia=""
  return 0
}

# Vários apps de uma vez (tools/apps/expo-go-todos.sh, ADR 0789): uma cópia por app, devolvidas juntas.
# Uso:  guardar_arquivos_apps "$root/apps/sac" "$root/apps/ponto"; trap '...; devolver_arquivos_apps' EXIT
_apps_guardados=()

guardar_arquivos_apps() {
  local dir
  for dir in "$@"; do
    guardar_arquivos_app "$dir"
    _apps_guardados+=("${_app_guardado_dir}|${_app_guardado_copia}")
    _app_guardado_copia=""
  done
  return 0
}

devolver_arquivos_apps() {
  local par
  for par in "${_apps_guardados[@]:-}"; do
    [ -n "$par" ] || continue
    _app_guardado_dir="${par%%|*}"
    _app_guardado_copia="${par#*|}"
    devolver_arquivos_app
  done
  _apps_guardados=()
  return 0
}

# Instala só quando falta ou o package-lock mudou. Usa npm ci, que não reescreve o package-lock; se o
# lock não bater com o package.json, cai no npm install (e o devolver_arquivos_app desfaz a regravação).
instalar_app() {
  # Também confere se o expo está lá: uma instalação interrompida deixava node_modules pela metade e o
  # app parava com "the module expo is not installed" (ADR 0763).
  if [ -d node_modules ] && [ node_modules -nt package-lock.json ] && [ -f node_modules/expo/package.json ]; then
    return 0
  fi
  echo "Instalando as dependências de $(basename "$PWD") (npm ci)..."
  if npm ci || npm install; then
    touch node_modules
  else
    echo "PAROU: o npm não instalou as dependências de $(basename "$PWD"). Confira a internet e rode de novo." >&2
    return 1
  fi
}
