#!/bin/bash
# deploy_moodle.sh: descarrega Moodle 5.3, crea moodledata i la base de dades,
# configura l'host virtual d'Apache, instal·la Moodle per CLI i en configura el cron.
#
# Ordre d'execució (des de la carpeta scripts/, com a root):
#   1. sudo ./install_lamp.sh
#   2. sudo ./deploy_moodle.sh
#   3. sudo ./setup_letsencrypt_https.sh
set -ex

cd "$(dirname "$0")"
source .env

MOODLE_DIR=/var/www/moodle
MOODLE_DATA=/var/moodledata
MOODLE_URL=https://download.moodle.org/download.php/direct/stable503/moodle-latest-503.tgz

# 1. Codi de Moodle 5.3 (darrera versió de la branca 503) a /var/www/moodle
if [ ! -f "$MOODLE_DIR/public/version.php" ]; then
    curl -fL -o /tmp/moodle.tgz "$MOODLE_URL"
    tar -xzf /tmp/moodle.tgz -C /var/www    # crea /var/www/moodle
    rm /tmp/moodle.tgz
fi
# www-data ha de poder escriure-hi el config.php i instal·lar connectors des del web
chown -R www-data:www-data "$MOODLE_DIR"

# Dependències de Composer (carpeta vendor/): si no hi són, la pàgina Entorn avisa
apt-get install -y composer
if [ ! -d "$MOODLE_DIR/vendor" ]; then
    (cd "$MOODLE_DIR" && sudo -u www-data COMPOSER_HOME=/tmp/composer \
        composer install --no-dev --classmap-authoritative --no-interaction)
fi

# 2. moodledata fora de la carpeta web, només per a www-data
mkdir -p "$MOODLE_DATA"
chown -R www-data:www-data "$MOODLE_DATA"
chmod 0770 "$MOODLE_DATA"

# 3. Base de dades (utf8mb4) i usuari de Moodle
mariadb <<SQL
CREATE DATABASE IF NOT EXISTS \`${BD_NOM}\` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${BD_USUARI}'@'localhost' IDENTIFIED BY '${BD_CONTRASENYA}';
ALTER USER '${BD_USUARI}'@'localhost' IDENTIFIED BY '${BD_CONTRASENYA}';
GRANT ALL PRIVILEGES ON \`${BD_NOM}\`.* TO '${BD_USUARI}'@'localhost';
FLUSH PRIVILEGES;
SQL

# 4. Host virtual d'Apache (port 80) amb el domini del .env.
# Només es copia si no hi és: Certbot l'edita per afegir-hi la redirecció a HTTPS.
if [ ! -f /etc/apache2/sites-available/moodle.conf ]; then
    export DOMINI
    envsubst '${DOMINI}' < ../conf/moodle.conf > /etc/apache2/sites-available/moodle.conf
fi
a2enmod rewrite        # el router de Moodle el necessita (conf/moodle.conf)
a2ensite moodle.conf
a2dissite 000-default.conf
apache2ctl configtest
systemctl reload apache2

# 5. Instal·lació de Moodle per línia d'ordres (crea config.php i les taules)
if [ ! -f "$MOODLE_DIR/config.php" ]; then
    sudo -u www-data php "$MOODLE_DIR/admin/cli/install.php" \
        --wwwroot="https://${DOMINI}" \
        --dataroot="$MOODLE_DATA" \
        --chmod=2770 \
        --dbtype=mariadb \
        --dbhost=localhost \
        --dbname="$BD_NOM" \
        --dbuser="$BD_USUARI" \
        --dbpass="$BD_CONTRASENYA" \
        --fullname="$NOM_COMPLET" \
        --shortname="$NOM_CURT" \
        --adminuser="$ADMIN_USUARI" \
        --adminpass="$ADMIN_CONTRASENYA" \
        --adminemail="$ADMIN_CORREU" \
        --non-interactive \
        --agree-license
fi
# El router ja està configurat a Apache (FallbackResource /r.php): ho diem a Moodle
# perquè la pàgina Entorn no avisi de «Router not configured».
grep -q 'routerconfigured' "$MOODLE_DIR/config.php" || \
    sed -i '/require_once/i $CFG->routerconfigured = true;' "$MOODLE_DIR/config.php"

# 6. Cron de Moodle cada minut, al crontab de www-data
echo "* * * * * /usr/bin/php $MOODLE_DIR/admin/cli/cron.php > /dev/null" | crontab -u www-data -
crontab -u www-data -l
