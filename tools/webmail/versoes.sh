# Versões fixas do webmail (ADR 0720), usadas pelo instalar.sh e pelo teste-local.sh.
# Trocar de versão: baixe o novo pacote, confira o SHA-256 e os commits, e teste com o teste-local.sh antes.
RC_VERSION="1.7.7"
RC_SHA256="cc9358a27cda7b3e62c4b6758897bc0f132fe58420d02b2e842be7e10a1dd3fb"
RC_URL="https://github.com/roundcube/roundcubemail/releases/download/${RC_VERSION}/roundcubemail-${RC_VERSION}-complete.tar.gz"
KOLAB_URL="https://github.com/kolab-roundcube-plugins-mirror"
# Agenda do Kolab 3.6.1 (nome:commit). Lista simples para rodar também no bash 3 do Mac.
KOLAB_PLUGINS="calendar:446e6b5faa12120fd55770a8a1eaf52207dd1f54 libcalendaring:6b1e06adfb0a89878afd8f9318e3217e432982e8 libkolab:979f679b1ca3734714e34276202d7e34f0c5742d"
TFA_URL="https://github.com/alexandregz/twofactor_gauthenticator"
TFA_COMMIT="b6afa8f44b1fb005a5a5e3e49e468070899b206a"

# Baixa e monta o Roundcube com a agenda e a verificação em duas etapas em $1 (pasta nova).
webmail_build() {
  local target="$1" tmp item plugin commit
  tmp="$(mktemp -d)"
  curl -fsSL -o "$tmp/rc.tgz" "$RC_URL"
  if command -v sha256sum >/dev/null; then
    echo "${RC_SHA256}  $tmp/rc.tgz" | sha256sum -c - >/dev/null
  else
    [ "$(shasum -a 256 "$tmp/rc.tgz" | cut -d' ' -f1)" = "$RC_SHA256" ]
  fi || { echo "PARE: o Roundcube baixado não confere com o SHA-256 esperado." >&2; rm -rf "$tmp"; return 1; }
  tar xzf "$tmp/rc.tgz" -C "$tmp"
  mv "$tmp/roundcubemail-${RC_VERSION}" "$target"
  rm -rf "$tmp"
  for item in $KOLAB_PLUGINS "twofactor_gauthenticator:$TFA_COMMIT"; do
    plugin="${item%%:*}"; commit="${item#*:}"
    if [ "$plugin" = "twofactor_gauthenticator" ]; then git clone -q "$TFA_URL" "$target/plugins/$plugin"; else git clone -q "$KOLAB_URL/$plugin" "$target/plugins/$plugin"; fi
    git -C "$target/plugins/$plugin" -c advice.detachedHead=false checkout -q "$commit"
    [ "$(git -C "$target/plugins/$plugin" rev-parse HEAD)" = "$commit" ] || { echo "PARE: commit inesperado em $plugin." >&2; return 1; }
    rm -rf "$target/plugins/$plugin/.git"
  done
  rm -f "$target/plugins/twofactor_gauthenticator/docker-compose.yaml"
  # Bibliotecas da agenda, sem rodar scripts de pacote. O ldap do Roundcube não é usado.
  ( cd "$target" && composer require --no-interaction --no-plugins --no-scripts --update-no-dev \
      --ignore-platform-req=ext-ldap \
      "sabre/vobject:~4.5.1" "pear/http_request2:^2.7" "caxy/php-htmldiff:~0.1" "lolli42/finediff:~1.0.3" )
  ( cd "$target" && composer audit --no-plugins --locked ) || echo "AVISO: o composer audit apontou algo acima."
}
