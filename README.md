# RA7-01 Implantació i personalització de Moodle al núvol (Google Cloud)

- Mòdul: M09 Implantació d'aplicacions web
- Cicle: ASIX (Administració de Sistemes Informàtics en Xarxa)
- Alumne: Sergi `[OMPLE: cognoms]`
- Data: 20/12/2026

> He fet el desplegament a Google Cloud en lloc d'AWS (amb el vistiplau de la professora `[REVISA]`), al projecte «My First Project» amb la prova gratuïta de Google Cloud. Els scripts i el tema no depenen del proveïdor. Aquestes són les equivalències entre AWS i Google Cloud:
>
> - EC2 correspon a Compute Engine.
> - L'AMI correspon a una imatge (Ubuntu 24.04 LTS de Canonical).
> - `t3.small` correspon a `e2-small`.
> - EBS (gp3) correspon a un disc persistent (balancejat).
> - El grup de seguretat correspon a les regles de tallafoc de la VPC.
> - La IP elàstica correspon a una IP externa estàtica.
> - El parell de claus (`.pem`) correspon a una clau SSH afegida a la VM.

> Les marques `[OMPLE: ...]` i `[REVISA: ...]` indiquen dades que encara s'han d'escriure o revisar. Abans de lliurar, cerca `[` al document i comprova que no en queda cap.

## Accés al Moodle

El Moodle és a https://moodle-sergi.duckdns.org. El centre és l'Institut Turó Blau (inventat), passeig del Turó, 3 · 08500 Vic.

Per entrar-hi hi ha dos usuaris de prova, tots dos al curs «Curs de prova»:

- Professor: Pere Professor, usuari `profe1`.
- Alumne: Anna Alumna, usuari `alumne1`.

Les contrasenyes no es publiquen al repositori.

## Contingut del repositori

```
.
├── README.md
├── conf
│   └── moodle.conf               # l'host virtual d'Apache (port 80)
├── scripts
│   ├── .env.example              # les variables, amb valors d'exemple
│   ├── install_lamp.sh
│   ├── setup_letsencrypt_https.sh
│   ├── deploy_moodle.sh
│   └── configura_attendance.php  # la configuració del connector Attendance
├── theme
│   └── turoblau/                 # el tema fill de Boost (theme_turoblau)
└── captures/                     # les captures de pantalla del README
```

---

## 1. Activitat 1. El servidor

La consola de Google Cloud (https://console.cloud.google.com) és en anglès, i per això els noms dels menús i dels botons surten en anglès. Sota cada pas hi ha l'ordre `gcloud` equivalent, que és opcional i es pot executar des de Cloud Shell.

### 1.1 Clau SSH

A AWS el parell de claus el genera la consola (`.pem`). Aquí el genero jo a l'ordinador i en pujo la part pública a la màquina virtual (VM).

```powershell
cd ~/.ssh
ssh-keygen -t ed25519 -f moodle-sergi -C sergi
```

Es creen `~/.ssh/moodle-sergi` (clau privada) i `~/.ssh/moodle-sergi.pub` (clau pública), de tipus ed25519. El comentari (`sergi`) és el nom d'usuari que Google Cloud crea a la VM. Les dues es guarden fora del repositori i, per si de cas, són al `.gitignore`. A Windows cal treure als altres usuaris els permisos sobre la clau privada perquè `ssh` l'accepti:

```powershell
icacls moodle-sergi /inheritance:r
icacls moodle-sergi /grant:r "$($env:USERNAME):(R)"
```

### 1.2 IP externa estàtica

A VPC network → IP addresses → Reserve external static IP address he reservat una IP que es diu `moodle-ip`, amb Network Service Tier Premium, IP version IPv4 i Type Regional a `europe-southwest1` (Madrid). A Attached to la deixo a None, perquè s'assigna en crear la VM, a l'1.3.

La IP reservada és 34.175.231.215. Així la IP pública no canvia quan s'atura i s'engega la VM.

```bash
gcloud compute addresses create moodle-ip --region=europe-southwest1 --network-tier=PREMIUM
```

### 1.3 Màquina virtual a Compute Engine

A Compute Engine → VM instances → Create instance he creat la VM amb aquestes opcions:

- A Machine configuration, el nom `moodle-sergi`, la regió `europe-southwest1` (Madrid) amb la zona `europe-southwest1-b`, i el tipus de màquina `e2-small` de la sèrie E2 (2 vCPU compartides, 2 GB de RAM).
- A OS and storage, amb Change, el sistema operatiu Ubuntu, versió Ubuntu 24.04.5 LTS (x86/64), i un disc d'arrencada Balanced persistent disk de 20 GB.
- A Networking, al Firewall marco Allow HTTP traffic i Allow HTTPS traffic, i a Network interfaces → External IPv4 address trio `moodle-ip` (la de l'1.2).
- A Security → Manage access, desmarco Control VM access through IAM permissions (OS Login desactivat) i a Add manually generated SSH keys → Add item hi poso el contingut de `moodle-sergi.pub`.

```bash
gcloud compute instances create moodle-sergi \
    --zone=europe-southwest1-b \
    --machine-type=e2-small \
    --image-family=ubuntu-2404-lts-amd64 --image-project=ubuntu-os-cloud \
    --boot-disk-size=20GB --boot-disk-type=pd-balanced \
    --tags=http-server,https-server \
    --address=moodle-ip
```

Amb `gcloud`, la clau SSH s'afegeix a part, des de VM instances → moodle-sergi → Edit → Security → Manage access → Add manually generated SSH keys.

![Creació de la màquina virtual](captures/01-gcp-crear-vm.png)

*Pantalla «Create an instance» amb `moodle-sergi`: `e2-small` a `europe-southwest1-b`, Ubuntu 24.04 LTS i disc balancejat de 20 GB.*

![Màquina virtual en execució](captures/02-gcp-vm-en-execucio.png)

*Compute Engine → VM instances: `moodle-sergi` en execució (marca verda) amb la IP externa 34.175.231.215.*

### 1.4 Regles de tallafoc de la VPC

En marcar Allow HTTP/HTTPS traffic, Google Cloud crea les regles `default-allow-http` i `default-allow-https` i posa les etiquetes de xarxa `http-server` i `https-server` a la VM. La xarxa `default` ja porta la regla `default-allow-ssh`, que obre el port 22 a tot Internet (`0.0.0.0/0`). A VPC network → Firewall → default-allow-ssh → Edit he canviat Source IPv4 ranges per la meva IP pública (`185.38.131.52/32`).

Les regles queden així:

- `default-allow-ssh`: port tcp:22, origen `185.38.131.52/32` (la meva IP), per administrar el servidor.
- `default-allow-http`: port tcp:80, origen 0.0.0.0/0 (VM amb l'etiqueta `http-server`), per a la validació de Let's Encrypt i la redirecció a HTTPS.
- `default-allow-https`: port tcp:443, origen 0.0.0.0/0 (VM amb l'etiqueta `https-server`), per a l'accés al Moodle.

La xarxa `default` també portava la regla `default-allow-rdp` (tcp:3389 obert a 0.0.0.0/0). RDP és l'escriptori remot de Windows, així que en una VM Linux no cal, i deixava un port obert a tot Internet sense motiu. L'he esborrada a VPC network → Firewall → default-allow-rdp → Delete. Després he comprovat que l'SSH i l'HTTPS continuen funcionant i que el port 3389 ja no respon.

```bash
gcloud compute firewall-rules update default-allow-ssh --source-ranges=185.38.131.52/32
gcloud compute firewall-rules delete default-allow-rdp      # no cal en Linux
# Només si la VM s'ha creat amb gcloud (la consola crea aquestes dues regles sola):
gcloud compute firewall-rules create default-allow-http --network=default --allow=tcp:80 --source-ranges=0.0.0.0/0 --target-tags=http-server
gcloud compute firewall-rules create default-allow-https --network=default --allow=tcp:443 --source-ranges=0.0.0.0/0 --target-tags=https-server
```

![Regles de tallafoc de la VPC](captures/03-gcp-tallafoc.png)

*VPC network → Firewall → `default-allow-ssh`: el port 22 només s'admet des de l'origen `185.38.131.52/32`.*

![IP externa estàtica assignada a la VM](captures/04-gcp-ip-estatica.png)

*VPC network → IP addresses: `moodle-ip` (34.175.231.215), de tipus «Static», a `europe-southwest1` i en ús per la VM `moodle-sergi`.*

### 1.5 Subdomini a DuckDNS

A https://www.duckdns.org/ he entrat amb el compte de Google, he creat el subdomini `moodle-sergi` i al camp *current ip* hi he posat la IP externa estàtica 34.175.231.215.

![Subdomini a DuckDNS](captures/05-duckdns.png)

*El subdomini `moodle-sergi.duckdns.org` apunta a 34.175.231.215 (el token i el correu estan tapats).*

Ho he comprovat des de l'ordinador:

```
> nslookup moodle-sergi.duckdns.org
Servidor:  dns.google
Address:  8.8.8.8

Respuesta no autoritativa:
Nombre:  moodle-sergi.duckdns.org
Address:  34.175.231.215
```

### 1.6 Connexió per SSH

L'usuari és `sergi`, el del comentari de la clau, i no `ubuntu`:

```bash
ssh -i ~/.ssh/moodle-sergi sergi@34.175.231.215
```

---

## 2. Activitat 2. El desplegament automatitzat

### 2.1 Els scripts

El desplegament fa servir tres scripts:

- `install_lamp.sh` instal·la Apache, MariaDB 11.4 i PHP 8.3 amb les extensions que demana Moodle. MariaDB ve del repositori oficial de MariaDB, perquè Moodle 5.3 demana com a mínim la 11.4 i Ubuntu 24.04 porta la 10.11. També posa `max_input_vars = 5000` al `php.ini` d'Apache i al de la CLI.
- `deploy_moodle.sh` descarrega la darrera versió de Moodle 5.3 (branca `stable503`) a `/var/www/moodle`. Instal·la Composer (paquet `composer` d'Ubuntu) i executa `composer install --no-dev --classmap-authoritative` com a `www-data`, perquè el `.tgz` no porta la carpeta `vendor/`. Després crea `/var/moodledata` (propietari `www-data`, permisos `0770`), la base de dades `utf8mb4` i l'usuari, activa `mod_rewrite` i instal·la l'host virtual `conf/moodle.conf`, amb el DocumentRoot a `public/`, `FallbackResource /r.php` i una regla de `mod_rewrite` que envia a `r.php` les adreces que no són fitxers. Per acabar, instal·la Moodle amb `admin/cli/install.php` en mode no interactiu, afegeix `$CFG->routerconfigured = true;` al `config.php` i configura el cron de `www-data` cada minut.
- `setup_letsencrypt_https.sh` instal·la Certbot i demana el certificat de Let's Encrypt en mode no interactiu. Certbot crea l'host virtual del port 443 i redirigeix el port 80 cap a HTTPS. L'script acaba amb `certbot renew --dry-run --no-random-sleep-on-renew` per comprovar la renovació automàtica.

Tots tres comencen amb `#!/bin/bash` i `set -ex` (s'aturen al primer error i mostren cada ordre) i carreguen les dades que canvien del fitxer `.env` amb `source .env`. El `.env` és al `.gitignore`; al repositori només hi ha el `.env.example`:

```bash
DOMINI=moodle-sergi.duckdns.org
CORREU_CERTBOT=sergi@example.com
BD_NOM=moodle
BD_USUARI=moodleuser
BD_CONTRASENYA=CanviaAixo_BD_2026!
ADMIN_USUARI=admin
ADMIN_CONTRASENYA=CanviaAixo_Admin_2026!
ADMIN_CORREU=sergi@example.com
NOM_COMPLET="Campus virtual Institut Turó Blau"
NOM_CURT="TuroBlau"
```

Aquest és l'host virtual (`conf/moodle.conf`), on `deploy_moodle.sh` substitueix `${DOMINI}` amb `envsubst`:

```apache
<VirtualHost *:80>
    ServerName ${DOMINI}
    DocumentRoot /var/www/moodle/public

    <Directory /var/www/moodle/public>
        AllowOverride None
        Require all granted
        DirectoryIndex index.php
        FallbackResource /r.php
    </Directory>

    ErrorLog ${APACHE_LOG_DIR}/moodle_error.log
    CustomLog ${APACHE_LOG_DIR}/moodle_access.log combined
</VirtualHost>
```

### 2.2 Execució pas a pas

Des de l'ordinador, copio el repositori a la VM (també es pot clonar amb `git clone`):

```bash
scp -i ~/.ssh/moodle-sergi -r conf scripts theme sergi@34.175.231.215:~/ra7-01/
```

A la VM:

```bash
cd ~/ra7-01/scripts
cp .env.example .env
nano .env                      # canviar el domini, el correu i les contrasenyes
chmod 600 .env
chmod +x *.sh

sudo ./install_lamp.sh
sudo ./deploy_moodle.sh
sudo ./setup_letsencrypt_https.sh
```

Cal respectar l'ordre, perquè `deploy_moodle.sh` deixa l'host virtual del port 80 i Certbot el necessita per validar el domini i crear-ne la versió HTTPS. El `wwwroot` ja s'instal·la amb `https://`, així que quan acaba el tercer script el Moodle funciona per HTTPS.

He executat els tres scripts sense modificar, en aquest ordre, i tots han acabat amb codi de sortida 0, sense cap pas manual entremig. Al final tenia PHP 8.3.6, MariaDB 11.4.14, Moodle 5.3.2+ (Build: 20261215) i un certificat de Let's Encrypt (emissor YE1) vàlid fins al 20/03/2027.

Comprovacions a la VM:

```bash
php -v | head -1                         # PHP 8.3.x
mariadb --version                        # 11.4.x
php -i | grep max_input_vars             # max_input_vars => 5000
sudo apache2ctl -S                       # moodle.conf (80) i moodle-le-ssl.conf (443)
sudo crontab -u www-data -l              # * * * * * /usr/bin/php /var/www/moodle/admin/cli/cron.php > /dev/null
sudo certbot certificates                # certificat vàlid per al domini
```

Sortida real al servidor. La llista de `apache2ctl -S` surt al final perquè l'ordre escriu per la sortida d'error, que es va barrejar amb la resta:

```
$ php -v | head -1
PHP 8.3.6 (cli) (built: Nov 18 2026 23:42:07) (NTS)
$ mariadb --version
mariadb from 11.4.14-MariaDB, client 15.2 for debian-linux-gnu (x86_64) using  EditLine wrapper
$ php -i | grep max_input_vars
max_input_vars => 5000 => 5000
$ sudo apache2ctl -S
$ sudo crontab -u www-data -l
* * * * * /usr/bin/php /var/www/moodle/admin/cli/cron.php > /dev/null
$ sudo certbot certificates
  Certificate Name: moodle-sergi.duckdns.org
    Domains: moodle-sergi.duckdns.org
    Expiry Date: 2027-03-20 14:47:06+00:00 (VALID: 89 days)
VirtualHost configuration:
*:443                  moodle-sergi.duckdns.org (/etc/apache2/sites-enabled/moodle-le-ssl.conf:2)
*:80                   moodle-sergi.duckdns.org (/etc/apache2/sites-enabled/moodle.conf:6)
ServerRoot: "/etc/apache2"
Main DocumentRoot: "/var/www/html"
Main ErrorLog: "/var/log/apache2/error.log"
Mutex mpm-accept: using_defaults
Mutex watchdog-callback: using_defaults
Mutex rewrite-map: using_defaults
Mutex ssl-stapling-refresh: using_defaults
Mutex ssl-stapling: using_defaults
Mutex ssl-cache: using_defaults
```

### 2.3 Resultat

La primera vegada que entro com a administrador, Moodle proposa registrar el lloc a moodle.org. Ho he saltat, perquè enviaria dades del lloc a Moodle HQ i per a la pràctica no cal.

![Moodle per HTTPS amb el cadenat](captures/06-https-cadenat.png)

*El tauler (Dashboard) del Moodle a `https://moodle-sergi.duckdns.org`, amb el cadenat de connexió segura a la barra d'adreces.*

![Pàgina Entorn sense errors](captures/07-entorn-sense-errors.png)

*Administració del lloc → Servidor → Entorn: Moodle 5.3.2+ i totes les comprovacions en «OK», també la de Composer després d'afegir `composer install` a `deploy_moodle.sh`.*

### 2.4 Prova des de zero

Per comprovar que els scripts no necessiten cap pas manual, el 20/12/2026 vaig crear una segona VM nova, `moodle-prova`, amb les mateixes opcions que `moodle-sergi` (Compute Engine → *Crear una similar*: `europe-southwest1-b`, `e2-small`, Ubuntu 24.04 LTS, disc de 20 GB i la mateixa clau SSH), però amb una IP externa efímera (34.175.239.64). Per no tocar el domini del Moodle bo, la prova va fer servir el domini `34-175-239-64.sslip.io`. El servei sslip.io resol aquest nom a la IP que porta escrita, i Let's Encrypt hi emet certificats igual que a DuckDNS.

A la VM nova, sense instal·lar res abans (no hi havia ni `/var/www`), vaig seguir només els passos de l'apartat 2.2:

```bash
sudo apt-get install -y git
git clone https://github.com/sergisunyol-web/ra7-01-moodle-gcp ~/ra7
cd ~/ra7/scripts
cp .env.example .env      # i hi canvio DOMINI=34-175-239-64.sslip.io i les contrasenyes
chmod +x *.sh
sudo ./install_lamp.sh
sudo ./deploy_moodle.sh
sudo ./setup_letsencrypt_https.sh
```

Els tres scripts van acabar amb exit 0: `install_lamp.sh` en 80 s, `deploy_moodle.sh` en 313 s i `setup_letsencrypt_https.sh` en 76 s.

En uns 8 minuts, sense cap pas manual, el Moodle responia per HTTPS. `http://` redirigia amb un 301 cap a `https://`, el certificat era de Let's Encrypt (vàlid fins al 20/03/2027) i el servidor tenia PHP 8.3.6, MariaDB 11.4.14 i el cron de `www-data`.

La prova em va fer trobar un error. `sudo -u www-data php admin/cli/checks.php` donava un error a *Router configuration*: una adreça encaminada acabada en `.php` (`/lib/exampleshimroute2.php`) tornava un 404 en lloc del 302 que espera Moodle. El servidor bo tenia el mateix error, però la pàgina Entorn no el mostra. Passa perquè, amb `mod_php`, PHP respon amb un 404 a un fitxer `.php` que no existeix abans que hi arribi el `FallbackResource`. Ho he corregit a `conf/moodle.conf` amb `mod_rewrite` (qualsevol adreça que no sigui un fitxer ni una carpeta va a `r.php`), i ara `deploy_moodle.sh` activa el mòdul amb `a2enmod rewrite`.

Amb aquest canvi va sortir un segon problema. Si Certbot troba `RewriteEngine` al fitxer, no l'afegeix al `VirtualHost`, i la redirecció a HTTPS deixava de funcionar. Per això la plantilla també activa `RewriteEngine On` a nivell de `VirtualHost`. Vaig refer l'host virtual de la VM de prova des de la plantilla nova i vaig tornar a executar `setup_letsencrypt_https.sh`. El resultat va ser una redirecció 301 a HTTPS, un 302 per a `exampleshimroute2.php`, un 200 a la pàgina d'entrada i «All 'status' checks OK» a `checks.php`. He aplicat el mateix canvi al servidor bo.

Acabada la prova, vaig esborrar la VM `moodle-prova` amb el seu disc (Compute Engine → Instàncies de VM → moodle-prova → Estat de la VM → Borrar). Com que la seva IP era efímera, no va quedar cap IP reservada per alliberar.

## 3. Activitat 3. La personalització

### 3.1 Estructura de directoris

A partir de Moodle 5.1, el codi separa el que és accessible des del web (`public/`) de la resta:

```
/var/www/moodle/            # codi de Moodle (no és accessible des del web)
├── config.php              # configuració del lloc
├── admin/cli/              # scripts de línia d'ordres
├── vendor/                 # dependències de Composer
└── public/                 # DocumentRoot d'Apache
    ├── index.php, r.php
    ├── theme/
    │   ├── boost/
    │   └── turoblau/       # el nostre tema fill
    └── mod/attendance/     # el connector instal·lat
/var/moodledata/            # dades del lloc (fora de la carpeta web)
```

La carpeta `public/` és l'única que serveix Apache (el `DocumentRoot`). Conté els fitxers PHP que es criden des del navegador (`index.php`, `r.php`…) i les carpetes dels connectors. Tot el que queda fora de `public/` no es pot demanar per URL.

El fitxer `config.php` guarda la configuració del lloc: la base de dades (tipus, host, nom, usuari i contrasenya), el `wwwroot` (l'URL) i el `dataroot` (on és moodledata). El crea `install.php`. Està a l'arrel del codi, fora de `public/`, perquè conté la contrasenya de la base de dades.

A `moodledata` hi van les dades que genera Moodle: fitxers que pugen els usuaris, memòria cau, sessions, fitxers temporals, idiomes personalitzats… És a `/var/moodledata`, fora de l'arbre web, i només hi té accés `www-data` (`0770`).

La carpeta `admin/cli` té els scripts de línia d'ordres per administrar el lloc sense navegador. S'executen com a `www-data`:

- `install.php` (instal·lació)
- `upgrade.php`
- `cfg.php` (llegir i canviar paràmetres)
- `purge_caches.php` (buidar la memòria cau)
- `uninstall_plugins.php`
- `cron.php` (tasques programades)…

A `public/theme` hi ha una carpeta per a cada tema (`boost`, `classic`, `turoblau`…). Un tema fill hereta d'un tema pare i només en canvia el que cal.

Cada connector té la seva carpeta a `public/`, segons el tipus: `mod/` (activitats), `blocks/`, `course/format/`, `theme/`… Dins hi ha com a mínim `version.php` (versió i nom del component, p. ex. `mod_attendance`) i `lang/en/` (cadenes d'idioma). Moodle detecta la carpeta nova i l'instal·la amb `admin/cli/upgrade.php` o des d'Administració del lloc → Notificacions.

Si moodledata fos dins de `public/`, Apache serviria els seus fitxers directament, sense passar pels controls de Moodle. Qualsevol persona que endevinés la ruta podria descarregar fitxers d'altres usuaris (treballs, notes, fitxers privats) o llegir sessions i fitxers de memòria cau. En el pitjor cas, podria pujar-hi un fitxer `.php` i executar-lo al servidor. Per això Moodle no deixa instal·lar-se si el `dataroot` és accessible des del web, i els fitxers sempre s'han de servir per `pluginfile.php`, que comprova els permisos.

### 3.2 Tema fill: `theme_turoblau`

He fet un tema fill de Boost (`$THEME->parents = ['boost']`) amb els colors de l'Institut Turó Blau: blau `#1E5AA8` com a color primari i groc `#F2A900` com a accent. El centre és inventat. El primer nom que vaig fer servir (Institut Puig Ventós) era el d'un institut real, i per això el vaig canviar.

```
theme/turoblau/
├── config.php                       # tema fill de Boost, funcions SCSS
├── version.php                      # theme_turoblau, requereix Moodle 5.3
├── lib.php                          # colors (pre-SCSS) i SCSS principal
├── classes/privacy/provider.php     # el tema no desa dades personals
├── lang/en/theme_turoblau.php       # cadenes (nom del tema, peu de pàgina)
├── lang/ca/theme_turoblau.php
├── pix/logo.png                     # logo del centre («TB»)
├── scss/turoblau.scss               # regles d'estil pròpies
└── templates/theme_boost/footer.mustache   # peu de pàgina sobreescrit
```

Els colors es defineixen a `theme_turoblau_get_pre_scss()` (a `lib.php`), que posa `$primary: #1E5AA8` i `$turoblau-accent: #F2A900` abans de compilar el SCSS de Boost. Així, tots els components de Bootstrap que fan servir el color primari (enllaços, botons, barra de progrés…) agafen el blau del centre.

El fitxer `scss/turoblau.scss` té quatre regles pròpies:

1. una línia groga sota la barra de navegació;
2. els botons principals en forma de píndola i en negreta;
3. el bloc del centre al peu de pàgina, blau amb vora groga;
4. una franja blava a la pàgina d'inici de sessió.

He sobreescrit la plantilla Mustache `templates/theme_boost/footer.mustache`. És una còpia de `public/theme/boost/templates/footer.mustache` de Moodle 5.3 amb un bloc nou que mostra el nom i l'adreça del centre (cadenes `footerschool` i `footeraddress` del tema).

El paràmetre Administració del lloc → Aparença → Logos només accepta `.jpg` i `.png`, i per això el logo és `pix/logo.png` («TB»). L'he desat com a *Logo* i *Logo compacte* (paràmetres `logo` i `logocompact` del component `core_admin`) amb un petit script PHP de línia d'ordres que fa servir la File API de Moodle. El resultat és el mateix que pujar-lo a mà a Aparença → Logos.

Per instal·lar el tema al servidor he fet servir aquestes ordres. El tema es fixa amb `cfg.php`, que equival a triar-lo a Administració del lloc → Aparença → Temes:

```bash
sudo cp -r ~/ra7-01/theme/turoblau /var/www/moodle/public/theme/
sudo chown -R www-data:www-data /var/www/moodle/public/theme/turoblau
sudo -u www-data php /var/www/moodle/admin/cli/upgrade.php --non-interactive
sudo -u www-data php /var/www/moodle/admin/cli/cfg.php --name=theme --set=turoblau
sudo -u www-data php /var/www/moodle/admin/cli/purge_caches.php
```

El tema amb el nom antic (`theme_puigventos`) ja estava instal·lat, i el vaig desinstal·lar:

```bash
sudo -u www-data php /var/www/moodle/admin/cli/uninstall_plugins.php --plugins=theme_puigventos --run
```

![Selecció del tema Turó Blau](captures/08-tema-seleccio.png)

*Administració del lloc → Aparença → Temes, amb Turó Blau com a tema actual.*

![Pàgina d'inici de sessió amb el tema](captures/09-tema-login.png)

*Pàgina d'inici de sessió amb el logo, la franja blava i el botó en forma de píndola.*

![Peu de pàgina del centre](captures/10-tema-peu-pagina.png)

*Peu de pàgina sobreescrit amb el nom i l'adreça de l'Institut Turó Blau sobre fons blau amb vora groga.*

### 3.3 Connector: Attendance (`mod_attendance`)

L'he triat perquè passar llista és una feina diària de qualsevol professor d'institut i Moodle no la porta de sèrie. Attendance permet crear sessions (una per classe), marcar cada alumne com a present, amb retard, excusat o absent, veure'n el percentatge d'assistència i treure'n informes. L'alumne veu la seva pròpia assistència. És un dels connectors més utilitzats del directori, el manté Dan Marsden (Catalyst IT) i té el codi a GitHub (https://github.com/danmarsden/moodle-mod_attendance). He instal·lat la versió `2026111201`, que requereix Moodle `2026081800` (5.3).

Per instal·lar-lo per línia d'ordres he descarregat la branca `MOODLE_503_STABLE` de GitHub, l'he copiat a `public/mod/attendance` i he executat l'actualització. A la VM no hi havia `unzip`, així que he descomprimit el ZIP amb el mòdul `zipfile` de Python (també es pot instal·lar `unzip` amb `sudo apt install unzip`).

```bash
cd /tmp
wget https://github.com/danmarsden/moodle-mod_attendance/archive/refs/heads/MOODLE_503_STABLE.zip
python3 -m zipfile -e MOODLE_503_STABLE.zip .
sudo cp -r moodle-mod_attendance-MOODLE_503_STABLE /var/www/moodle/public/mod/attendance
sudo chown -R www-data:www-data /var/www/moodle/public/mod/attendance
sudo -u www-data php /var/www/moodle/admin/cli/upgrade.php --non-interactive
```

Des del web, l'alternativa és descarregar el ZIP de https://moodle.org/plugins/mod_attendance, pujar-lo a Administració del lloc → Connectors → Instal·la connectors i després actualitzar la base de dades a Notificacions.

Per provar-lo he creat el curs «Curs de prova» (nom curt `PROVA`) i els usuaris `profe1` («Pere Professor») i `alumne1` («Anna Alumna»), amb correus `@turoblau.example`. Ho he fet amb un petit script PHP de línia d'ordres (`user_create_user`, `create_course` i inscripció manual): `profe1` hi és professor amb permís d'edició (*editingteacher*) i `alumne1` hi és alumne (*student*).

El primer ús al curs de prova, amb la configuració per defecte, ha estat aquest:

1. Com a `profe1`, he afegit l'activitat *Attendance* «Assistència» a la secció 1 del Curs de prova.
2. Hi he creat una sessió el 20/12/2026 («Regular class session»; més endavant l'script de configuració l'ha posada de 9 a 11 h i l'ha anomenada «Sessió inicial de prova»).
3. He passat llista: Anna Alumna, *Present* (P, 2/2, 100 %).
4. Com a `alumne1`, he obert l'activitat i s'hi veu la pròpia assistència: *Present*, 2/2, 100 %.

Per adaptar el connector a un institut català he escrit l'script [`scripts/configura_attendance.php`](scripts/configura_attendance.php), que es pot tornar a executar sense duplicar res:

```bash
# www-data no pot llegir la carpeta personal: es copia a /tmp
sudo cp scripts/configura_attendance.php /tmp/
sudo -u www-data php /tmp/configura_attendance.php --curs=PROVA --professor=profe1
# opcions: --activitat="Assistència" (només aquesta activitat), --sessio-ara (sessió de prova oberta ara)
```

Abans he canviat el fus horari del lloc de `Europe/London` a `Europe/Madrid`, perquè les hores de les sessions siguin les de Vic:

```bash
sudo -u www-data php /var/www/moodle/admin/cli/cfg.php --name=timezone --set=Europe/Madrid
```

Els canvis que fa l'script a la configuració del lloc (Connectors → Attendance) són aquests:

- Avisos d'absències (`enablewarnings`): passen de No a Sí, per avisar l'alumne quan falta massa.
- Percentatge i sessions mínimes (`warningpercent`, `warnafter`): de 70 % i 5 sessions a 80 % i 4. Segueix una norma del centre inventada per a la pràctica, que demana un 80 % d'assistència per mantenir l'avaluació contínua.
- L'assumpte i el text del correu d'avís passen de l'anglès al català, perquè l'alumnat és d'aquí.
- L'alumnat pot marcar la seva assistència a les sessions noves (`studentscanmark_default`): de No a Sí, així el professor no ha de passar llista d'un en un.
- Marcatge automàtic per defecte (`automark_default`): de Desactivat a En tancar la sessió. Qui no s'ha marcat queda com a absent.
- Impedir compartir IP (`preventsharedip`): es manté a No, perquè a l'institut tots els alumnes surten a Internet per la mateixa IP pública.

Als estats (els per defecte i els de l'activitat), els noms en anglès P, A, L, E (Present, Absent, Late, Excused) passen a ser en català: P Present (2 punts), R Retard (1), J Justificada (1) i A Absent (0). Abans l'alumne podia triar qualsevol estat durant tota la sessió; ara pot triar *Present* els primers 15 minuts i *Retard* fins als 60 minuts, i no pot triar mai *Justificada* ni *Absent*. Així qui arriba tard no es pot posar «Present», i la falta justificada la posa el professor. L'estat automàtic quan l'alumne no es marca era cap i ara és *Absent*; l'aplica el marcatge automàtic en tancar la sessió.

A l'activitat «Assistència», la nota màxima passa de 100 a 10, que és l'escala de notes habitual. L'avís d'absències, que no existia, salta quan l'alumne queda per sota del 80 % després de 4 sessions i arriba a l'alumne i també a `profe1`, perquè el professor sàpiga qui falta. A la sessió que ja hi havia, l'script n'afegeix 10 de setmanals, els dilluns de 9 a 11 h, de l'11/01/2027 al 15/03/2027, amb automarcatge i esdeveniment al calendari, que cobreixen el calendari del trimestre.

Per provar l'automarcatge he fet servir `--sessio-ara`, amb el qual l'script crea també una sessió que comença en aquell moment. Com a `alumne1`, dins dels primers 15 minuts, *Submit attendance* només deixa triar *Present* o *Retard* (captura 21). En desar-ho, el registre queda com a *Present*, 2/2, amb l'observació *Self-recorded* (captura 22). La nota de l'activitat al llibre de qualificacions és 10/10.

![Connector instal·lat](captures/11-connector-installat.png)

*Administració del lloc → Connectors → Visió general dels connectors, apartat «Additional plugins»: `mod_attendance` instal·lat, versió 2026111201.*

![Passar llista com a professor](captures/12-connector-professor.png)

*Informe de l'activitat «Assistència» vist per `profe1`: Anna Alumna marcada com a present a la sessió del 20/12/2026 (2/2, 100 %).*

![Assistència vista per l'alumne](captures/13-connector-alumne.png)

*`alumne1` veu la seva assistència al Curs de prova: Present, 2/2, 100 %.*

![Automarcatge de l'alumne](captures/21-attendance-automarcatge.png)

*`alumne1` marca la seva assistència a la sessió de prova: només hi surten *Present* i *Retard*, els estats que l'alumne pot triar en aquell moment.*

![Assistència registrada per l'alumne](captures/22-attendance-registrada.png)

*Després de desar: «Your attendance in this session has been recorded», *Present* 2/2 i l'observació *Self-recorded*.*

### 3.4 Textos: personalització de l'idioma

L'idioma del lloc és l'anglès (`en`), que és el que `install.php` deixa per defecte. Des de la interfície web, a Administració del lloc → Idioma → Personalització de l'idioma (*Language customisation*), he triat `en`, he obert el component `core` i he canviat aquestes cadenes del fitxer `moodle.php`:

- `home`: de «Home» a «Turó Blau campus».
- `mycourses`: de «My courses» a «My Turó Blau courses».
- `loginwelcomeback`: de «Welcome back» a «Benvingut/da al campus Turó Blau!».

En acabar he fet clic a Desa els canvis al paquet d'idioma. Les cadenes personalitzades es desen a `moodledata/lang/en_local/moodle.php` (ho he comprovat al servidor), així que no es toca cap fitxer del nucli i els canvis es mantenen quan s'actualitza Moodle. Si més endavant s'instal·la el paquet `ca` i es posa com a idioma per defecte, caldrà repetir els canvis per a `ca`.

A Moodle 5.3, els enllaços *Home* i *My courses* de la navegació superior estan desactivats per defecte (`enablemyhome = 0`, `enablemycourses = 0`), i sense ells les cadenes `home` i `mycourses` no es veurien. Els he activat amb aquestes ordres, que equivalen a Administració del lloc → Aparença → Navegació:

```bash
sudo -u www-data php /var/www/moodle/admin/cli/cfg.php --name=enablemyhome --set=1
sudo -u www-data php /var/www/moodle/admin/cli/cfg.php --name=enablemycourses --set=1
```

![Personalització de l'idioma](captures/14-idioma-personalitzacio.png)

*Editor de la personalització de l'idioma (`en`, component `core`) amb les cadenes `home`, `mycourses` i `loginwelcomeback` modificades.*

![Cadenes canviades a la interfície](captures/15-idioma-resultat.png)

*La pàgina «My Turó Blau courses» i la navegació superior amb «Turó Blau campus» i «My Turó Blau courses».*

### 3.5 Resum de les personalitzacions

Aquest és el resum de cada personalització, per què l'he fet, on és i com he comprovat que funciona:

- Nom del lloc, perquè el campus porti el nom del centre. Es defineix al `.env` (`NOM_COMPLET="Campus virtual Institut Turó Blau"`, `NOM_CURT="TuroBlau"`) i passa a `install.php --fullname --shortname`. El nom surt a la pestanya del navegador i a la pàgina d'inici.
- Tema fill `theme_turoblau`, per tenir l'aparença del centre sense tocar Boost. És a `public/theme/turoblau/` i s'activa amb `cfg.php --name=theme --set=turoblau` (Aparença → Temes). El tema està actiu a totes les pàgines (captura 08).
- Colors del centre (blau i groc), per a la identitat visual. Són a `lib.php` (`theme_turoblau_get_pre_scss`). Els botons, els enllaços i la barra de navegació surten en blau i groc.
- Logo, també per a la identitat visual. He desat `pix/logo.png` als paràmetres `logo` i `logocompact` (Aparença → Logos) amb la File API. El logo surt a la pàgina d'inici de sessió i a la barra superior (captura 09).
- 4 regles SCSS amb l'estil propi del centre, a `scss/turoblau.scss`. Es veuen a la línia groga de la barra, els botons en forma de píndola, el peu blau i la franja del login (captures 09 i 10).
- Peu de pàgina amb el nom i l'adreça del centre, a `templates/theme_boost/footer.mustache` i `lang/*/theme_turoblau.php`. El peu surt a totes les pàgines (captura 10).
- Connector Attendance, per passar llista a classe. És a `public/mod/attendance/` (branca `MOODLE_503_STABLE`, versió 2026111201), amb `upgrade.php`. L'he configurat amb `scripts/configura_attendance.php` (estats en català, avisos al 80 %, automarcatge, nota sobre 10 i 10 sessions). El professor passa llista, l'alumne la consulta i l'alumne es marca sol (captures 11, 12, 13, 21 i 22).
- 3 cadenes d'idioma amb textos propis del campus, fetes a Idioma → Personalització de l'idioma (`en`) i desades a `moodledata/lang/en_local/moodle.php`. Els textos nous surten a la navegació (captura 15).
- Enllaços *Home* i *My courses*, perquè es vegin a la navegació i, amb ells, les cadenes noves. Els he activat amb `cfg.php --name=enablemyhome --set=1` i `--name=enablemycourses --set=1` (Aparença → Navegació). Els dos enllaços surten a la barra superior (captura 15).

### 3.6 Verificació

Les comprovacions del professor les he fet entrant com a `profe1` amb l'opció Entra com a (*Log in as*) de l'administrador. Les de l'alumne, en canvi, les he fet iniciant sessió de debò com a `alumne1`.

Amb tots dos usuaris el tema, els colors i el logo es veuen bé, el peu de pàgina del centre també, i les cadenes d'idioma surten personalitzades. A Attendance, `profe1` crea la sessió i passa llista sense problemes. `alumne1` veu la seva assistència (Present, 2/2, 100 %) i es pot marcar ell mateix a la sessió de prova (*Self-recorded*). Totes aquestes proves han donat OK.

![Tema vist pel professor](captures/16-verificacio-professor.png)

*El Curs de prova vist per `profe1` (Pere Professor), amb el tema i el logo del centre.*

![Tema vist per l'alumne](captures/17-verificacio-alumne.png)

*El Curs de prova vist per `alumne1` (Anna Alumna), amb el mateix tema i les cadenes personalitzades.*

Després he buidat la memòria cau i ho he tornat a comprovar tot:

```bash
sudo -u www-data php /var/www/moodle/admin/cli/purge_caches.php
```

![Canvis després de buidar la memòria cau](captures/18-verificacio-despres-cau.png)

*La pàgina «My Turó Blau courses» com a `alumne1` després de `purge_caches.php`. El tema, el peu de pàgina i les cadenes es mantenen.*

---

## 4. Activitat 4. Neteja

`[OMPLE: encara no s'ha fet; es farà quan la pràctica estigui avaluada]`

Quan la pràctica estigui avaluada, faré aquests passos a la consola de Google Cloud:

1. A Compute Engine → VM instances, esborrar (*Delete*) la VM `moodle-sergi` i la de prova, si encara hi és. El disc d'arrencada s'esborra amb la VM.
2. A Compute Engine → Disks, comprovar que no queda cap disc i esborrar els que quedin.
3. A Compute Engine → Snapshots, esborrar totes les snapshots, si n'hi ha.
4. A VPC network → IP addresses, seleccionar `moodle-ip` i fer Release static address. Esborrar la VM no allibera la IP, i una IP estàtica sense assignar es cobra més cara.
5. A VPC network → Firewall, esborrar `default-allow-http` i `default-allow-https`, que es van crear amb la VM. La regla `default-allow-rdp` ja la vaig esborrar a l'activitat 1. La regla `default-allow-ssh` ja venia amb la xarxa `default`: la puc deixar, restringida a la meva IP, o esborrar-la també.
6. Esborrar `moodle-sergi` i `moodle-sergi.pub` de `~/.ssh` a l'ordinador. La clau pública era a la VM i s'esborra amb ella.
7. Esborrar el subdomini a DuckDNS.
8. Opcionalment, tancar tot el projecte des de IAM & Admin → Settings → Shut down.

```bash
gcloud compute instances delete moodle-sergi --zone=europe-southwest1-b
gcloud compute addresses delete moodle-ip --region=europe-southwest1
gcloud compute firewall-rules delete default-allow-http default-allow-https
gcloud compute disks list; gcloud compute snapshots list; gcloud compute addresses list   # han de sortir buides
```

![VM esborrades](captures/19-neteja-gcp-vm.png)

*Compute Engine → VM instances sense cap VM.* `[OMPLE: fes aquesta captura quan s'hagi posat la nota]`

![IP alliberada](captures/20-neteja-gcp-ip.png)

*VPC network → IP addresses sense cap IP estàtica.* `[OMPLE: fes aquesta captura quan s'hagi posat la nota]`

---

## Problemes i solucions

1. Moodle 5.3 no admetia la versió de MariaDB d'Ubuntu. Ubuntu 24.04 porta MariaDB 10.11 i Moodle 5.3 demana la 11.4. Per això `install_lamp.sh` afegeix el repositori oficial de MariaDB amb la sèrie 11.4 (la versió instal·lada és la 11.4.14).

2. `setup_letsencrypt_https.sh` es quedava aturat uns minuts al final. Sense terminal (TTY), `certbot renew --dry-run` espera un temps a l'atzar (fins a uns 8 minuts) abans de provar la renovació. Ho he resolt afegint `--no-random-sleep-on-renew` a l'ordre del script.

3. La pàgina Entorn mostrava un avís a la comprovació de Composer, perquè el paquet `.tgz` de Moodle no porta la carpeta `vendor/`. Ara `deploy_moodle.sh` instal·la Composer i executa `composer install --no-dev --classmap-authoritative` com a `www-data`. Després d'això, totes les comprovacions surten en «OK».

4. Les cadenes noves `home` i `mycourses` no es veien. A Moodle 5.3 els enllaços *Home* i *My courses* estan desactivats per defecte (`enablemyhome = 0`, `enablemycourses = 0`), així que els he activat amb `cfg.php` (Aparença → Navegació).

5. El nom del centre que havia triat era d'un institut real. «Institut Puig Ventós» existeix de debò, i l'enunciat demana un centre inventat. Ho he canviat tot a «Institut Turó Blau» (nom del lloc, tema `theme_turoblau`, peu, cadenes i README) i he desinstal·lat `theme_puigventos` amb `uninstall_plugins.php`.

6. No es podia descomprimir el ZIP del connector perquè a la VM no hi havia `unzip`. L'he descomprimit amb `python3 -m zipfile -e` (també es pot instal·lar `unzip` amb `apt`).

7. `checks.php` donava error a *Router configuration* (`/lib/exampleshimroute2.php` tornava 404). Amb `mod_php`, PHP respon amb un 404 a un `.php` inexistent abans que actuï el `FallbackResource`. He afegit una regla de `mod_rewrite` a `conf/moodle.conf` que envia a `r.php` tot el que no és fitxer ni carpeta, i `a2enmod rewrite` a `deploy_moodle.sh`.

8. Després d'afegir `mod_rewrite`, `http://` ja no redirigia a HTTPS. Certbot no afegeix `RewriteEngine on` al `VirtualHost` si ja en troba un al fitxer (el del `<Directory>`). Per solucionar-ho he posat `RewriteEngine On` també a nivell de `VirtualHost` a la plantilla.

## Valoració personal

`[REVISA: encara per escriure amb la teva experiència; aquest és un esborrany]`

El que m'ha costat més ha estat aconseguir que els scripts funcionessin sense cap pas manual i entendre en quin ordre s'han d'executar, perquè Certbot necessita que l'host virtual del port 80 ja existeixi i que el domini ja apunti al servidor.

He après a desplegar una aplicació web real a Google Cloud (Compute Engine, regles de tallafoc de la VPC, IP externa estàtica i claus SSH), a automatitzar una instal·lació amb Bash i un `.env` i a configurar HTTPS amb Let's Encrypt. També he après a personalitzar Moodle sense tocar el nucli, amb un tema fill, plantilles Mustache, connectors i la personalització de l'idioma, i he entès per què `public/` i `moodledata` han d'estar separats.

Com a millora, faria que els scripts també instal·lessin el tema i el connector, i afegiria còpies de seguretat automàtiques de la base de dades i de moodledata.

## Temps dedicat

`[OMPLE: posa-hi les hores reals]`

Hores per activitat:

- Lectura de la teoria i de l'enunciat: `[OMPLE]`
- Activitat 1. El servidor: `[OMPLE]`
- Activitat 2. El desplegament automatitzat (inclou la prova des de zero): `[OMPLE]`
- Activitat 3. La personalització: `[OMPLE]`
- Activitat 4. Neteja: `[OMPLE]`
- Documentació (README i captures): `[OMPLE]`
- Total: `[OMPLE]`
