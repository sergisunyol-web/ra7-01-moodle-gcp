#!/bin/bash
# setup_letsencrypt_https.sh: instal·la Certbot i demana un certificat de Let's Encrypt
# per al domini, en mode no interactiu. Certbot crea l'host virtual HTTPS (443)
# a partir de moodle.conf i redirigeix HTTP cap a HTTPS.
# Cal que el domini ja apunti a la IP pública del servidor i que el port 80 estigui obert.
#
# Ordre d'execució (des de la carpeta scripts/, com a root):
#   1. sudo ./install_lamp.sh
#   2. sudo ./deploy_moodle.sh   (deixa l'host virtual moodle.conf al port 80)
#   3. sudo ./setup_letsencrypt_https.sh
set -ex

cd "$(dirname "$0")"
source .env

export DEBIAN_FRONTEND=noninteractive
apt-get install -y certbot python3-certbot-apache

certbot --apache -d "$DOMINI" --agree-tos -m "$CORREU_CERTBOT" \
    --non-interactive --redirect --keep-until-expiring

# Comprova que la renovació automàtica funciona
certbot renew --dry-run --no-random-sleep-on-renew   # sense terminal, certbot espera fins a 8 min a l'atzar
