#!/bin/bash
# install_lamp.sh: instal·la Apache, MariaDB 11.4 i PHP 8.3 amb les extensions de Moodle 5.3.
#
# Ordre d'execució (des de la carpeta scripts/, com a root):
#   1. sudo ./install_lamp.sh
#   2. sudo ./deploy_moodle.sh
#   3. sudo ./setup_letsencrypt_https.sh
set -ex

cd "$(dirname "$0")"
source .env

export DEBIAN_FRONTEND=noninteractive

apt-get update
# --force-confold: si un fitxer de configuració ha canviat, es queda el que hi ha (sense preguntar)
apt-get -y -o Dpkg::Options::=--force-confdef -o Dpkg::Options::=--force-confold upgrade
apt-get install -y apache2 curl ca-certificates gettext-base   # gettext-base: envsubst

# MariaDB: Moodle 5.3 demana com a mínim la 11.4 i Ubuntu 24.04 porta la 10.11,
# per això afegim el repositori oficial de MariaDB amb la sèrie 11.4 (LTS).
if ! ls /etc/apt/sources.list.d/mariadb.* > /dev/null 2>&1; then
    # Primer es descarrega i després s'executa: així set -e s'atura si la descàrrega falla
    curl -fsSL -o /tmp/mariadb_repo_setup https://r.mariadb.com/downloads/mariadb_repo_setup
    bash /tmp/mariadb_repo_setup --mariadb-server-version="mariadb-11.4"
fi
apt-get update
apt-get install -y mariadb-server
mariadb --version | grep -q ' 11\.4\.'   # s'atura si no s'ha instal·lat la 11.4
systemctl enable --now mariadb

# PHP 8.3 (el d'Ubuntu 24.04) amb les extensions de l'environment.xml de Moodle 5.3.
# A php8.3-common ja hi ha ctype, iconv, fileinfo, sodium, exif, tokenizer...
apt-get install -y \
    php8.3 libapache2-mod-php8.3 php8.3-cli php8.3-common \
    php8.3-mysql php8.3-curl php8.3-zip php8.3-gd php8.3-intl \
    php8.3-mbstring php8.3-xml php8.3-soap php8.3-opcache

# max_input_vars = 5000 al php.ini d'Apache i al de la línia d'ordres (CLI)
for INI in /etc/php/8.3/apache2/php.ini /etc/php/8.3/cli/php.ini; do
    sed -i 's/^;\?\s*max_input_vars\s*=.*/max_input_vars = 5000/' "$INI"
    grep -q '^max_input_vars = 5000' "$INI"
done

systemctl enable apache2
systemctl restart apache2

php -v
mariadb --version
