# Installation Dolibarr — environnement de développement local

Guide reproductible pour installer Dolibarr en local, explorer le code et préparer le développement du module de devis.

---

## 1. Prérequis

- Docker + Docker Compose installés (Docker Desktop sur Windows/Mac, ou `docker` + `docker-compose-plugin` sur Linux)
- Un port libre en local (8080 par défaut dans ce guide)
- ~2 Go d'espace disque

Vérifier l'installation :
```bash
docker --version
docker compose version
```

---

## 2. Installation via Docker (recommandé)

C'est l'option la plus simple à reproduire à l'identique sur une autre machine : il suffit de copier ce dossier et de relancer `docker compose up`.

### 2.1 Créer le projet

```bash
mkdir dolibarr-dev
cd dolibarr-dev
```

### 2.2 Créer le fichier `docker-compose.yml`

Les mots de passe ne sont **pas** écrits en dur ici — ils viennent d'un fichier `.env` (voir §2.3), ce qui est indispensable si ce dossier part sur GitHub, même en repo privé.

```yaml
version: '3.8'

services:
  mariadb:
    image: mariadb:10.11
    container_name: dolibarr-db
    restart: unless-stopped
    environment:
      MYSQL_ROOT_PASSWORD: ${DB_ROOT_PASSWORD}
      MYSQL_DATABASE: ${DB_NAME}
      MYSQL_USER: ${DB_USER}
      MYSQL_PASSWORD: ${DB_PASSWORD}
    volumes:
      - db_data:/var/lib/mysql
    ports:
      - "3306:3306"

  dolibarr:
    image: dolibarr/dolibarr:${DOLIBARR_VERSION}
    container_name: dolibarr-app
    restart: unless-stopped
    depends_on:
      - mariadb
    environment:
      DOLI_DB_HOST: mariadb
      DOLI_DB_NAME: ${DB_NAME}
      DOLI_DB_USER: ${DB_USER}
      DOLI_DB_PASSWORD: ${DB_PASSWORD}
      DOLI_ADMIN_LOGIN: ${DOLI_ADMIN_LOGIN}
      DOLI_ADMIN_PASSWORD: ${DOLI_ADMIN_PASSWORD}
      DOLI_URL_ROOT: http://localhost:8080
      PHP_INI_DATE_TIMEZONE: Europe/Paris
    volumes:
      - dolibarr_html:/var/www/html
      - dolibarr_documents:/var/www/documents
      # Montage local pour accéder au code source facilement depuis ton éditeur
      - ./custom-modules:/var/www/html/custom
    ports:
      - "8080:80"

volumes:
  db_data:
  dolibarr_html:
  dolibarr_documents:
```

### 2.3 Créer les fichiers d'environnement

Deux fichiers séparés : un **modèle versionné** (`.env.example`, sans secrets) et le **vrai fichier** (`.env`, avec tes valeurs, jamais versionné — voir §8).

`.env.example` (à commiter dans Git) :
```bash
DOLIBARR_VERSION=latest
DB_NAME=dolibarr
DB_USER=dolibarr
DB_PASSWORD=changeme
DB_ROOT_PASSWORD=changeme
DOLI_ADMIN_LOGIN=admin
DOLI_ADMIN_PASSWORD=changeme
```

Puis en local, sur chaque machine :
```bash
cp .env.example .env
# éditer .env avec tes vraies valeurs (elles peuvent différer entre tes 2 stations, aucun souci)
```

### 2.4 Lancer l'environnement

```bash
docker compose up -d
```

Attendre ~30 secondes le temps que MariaDB et Dolibarr s'initialisent, puis vérifier :
```bash
docker compose logs -f dolibarr
```

### 2.4 Accéder à l'application

- URL : `http://localhost:8080`
- Login : `admin`
- Mot de passe : `adminpass`

L'installation se termine automatiquement au premier lancement (grâce aux variables `DOLI_*`). Si un écran d'installation apparaît, laisser les valeurs par défaut (la base est déjà configurée par les variables d'environnement).

---

## 3. Activer le mode développeur dans Dolibarr

Une fois connecté en admin :

1. Aller dans **Accueil > Configuration > Modules/Applications**
2. En haut à droite, cliquer sur l'icône de recherche et taper **"Module Builder"**
3. Activer le module **Module Builder** (`modModuleBuilder`)
4. Aller dans **Accueil > Configuration > Modules > Développeur** (menu qui apparaît une fois le module activé)

Ça te donne accès à :
- La génération de squelette de module (utile pour comprendre l'arborescence attendue)
- L'édition à chaud des fichiers de langue, des permissions, des menus
- Le mode debug (affichage des requêtes SQL, des hooks déclenchés, etc.)

Pour activer les logs/debug complets, aussi utile en exploration :
**Configuration > Sécurité > Sécurité des sessions** → et dans `conf/conf.php` (accessible via le volume monté) :
```php
$dolibarr_main_prod = 0;
```

---

## 4. Explorer le code source (partie devis)

Le code source complet est dans le conteneur, monté sur le volume `dolibarr_html`. Pour y accéder facilement depuis ton éditeur en local :

```bash
docker compose exec dolibarr bash
# ou pour copier le code source complet en local :
docker cp dolibarr-app:/var/www/html ./dolibarr-source
```

Fichiers clés à regarder pour le module devis :
- `htdocs/comm/propal/card.php` — page de création/édition d'un devis (à ne jamais modifier directement)
- `htdocs/core/class/commonobject.class.php` — classe mère, logique des extrafields
- `htdocs/comm/propal/class/propal.class.php` — objet métier "Propal" (devis)
- `htdocs/core/triggers/` — exemples de triggers existants
- `htdocs/custom/` — c'est ici (ou dans `./custom-modules` en local grâce au volume) que ton futur module doit vivre, jamais dans `htdocs/` directement

---

## 5. Reproduire cet environnement sur une autre machine (via Git)

Git est la méthode recommandée pour synchroniser entre tes deux stations — voir §6 pour le détail du `.gitignore` et du workflow. En résumé :

1. Installer Docker Desktop (ou Docker Engine sous Linux) et Git sur la nouvelle machine
2. `git clone <url-de-ton-repo>`
3. `cp .env.example .env` puis éditer `.env` avec les valeurs locales
4. `docker compose up -d`
5. Se reconnecter sur `http://localhost:8080`

Le code de ton module (`custom-modules/`) arrive automatiquement via le clone Git — pas besoin de clé USB ni de copie manuelle.

**Pour transporter aussi les données de test** (devis déjà créés en base, hors scope Git — voir pourquoi en §6) :
```bash
docker run --rm -v dolibarr-dev_db_data:/data -v $(pwd):/backup alpine tar czf /backup/db_backup.tar.gz -C /data .
```
Et à l'import sur la nouvelle machine, après un premier `docker compose up -d` puis arrêt :
```bash
docker run --rm -v dolibarr-dev_db_data:/data -v $(pwd):/backup alpine tar xzf /backup/db_backup.tar.gz -C /data
```
Ce fichier `.tar.gz` se transfère à part (cloud, clé USB) — il ne doit **pas** aller dans Git (voir §6.2).

---

## 6. Gestion Git et `.gitignore`

### 6.1 Structure du repo

```
dolibarr-dev/
├── .git/
├── .gitignore
├── .env.example        ← versionné (modèle sans secrets)
├── .env                 ← NON versionné (tes vraies valeurs)
├── docker-compose.yml   ← versionné
├── custom-modules/      ← versionné (ton code, le vrai livrable)
│   └── tonmodule/
├── dolibarr-source/     ← NON versionné (copie du core, juste pour lecture/référence)
└── docs/                 ← versionné (ce guide, doc utilisateur, changelog...)
```

### 6.2 Ce qui va dans Git, et pourquoi

| Élément | Versionné ? | Pourquoi |
|---|---|---|
| `custom-modules/` (ton code) | ✅ Oui | C'est le vrai livrable, l'historique de version est précieux pour le suivi client |
| `docker-compose.yml` | ✅ Oui | Décrit l'infra, doit être partagé et versionné comme du code |
| `.env.example` | ✅ Oui | Modèle sans secrets, sert de documentation des variables attendues |
| `docs/` (guides, changelog) | ✅ Oui | Fait partie des livrables |
| `.env` | ❌ Non | Contient les mots de passe réels — si ça part sur GitHub même en privé, c'est une fuite de secret |
| `dolibarr-source/` | ❌ Non | Simple copie du core Dolibarr pour lecture (obtenue via `docker cp`), volumineuse et régénérable à tout moment, ce n'est pas du code que tu produis |
| Volumes Docker (`db_data`, `dolibarr_html`...) | ❌ Non | Gérés par Docker, jamais des fichiers du repo — même logique que `node_modules` |
| `db_backup.tar.gz` | ❌ Non (sauf besoin précis) | Fichier binaire lourd, données de test jetables — Git n'est pas fait pour ça. Si tu as besoin de fixtures de test réutilisables, préfère un petit script SQL de seed versionné plutôt qu'un dump complet |
| Fichiers IDE (`.vscode/`, `.idea/`) | ❌ Non | Spécifiques à ta machine/config perso |
| Fichiers OS (`.DS_Store`, `Thumbs.db`) | ❌ Non | Bruit, aucune valeur pour le projet |

### 6.3 Fichier `.gitignore` complet

```gitignore
# Secrets — ne jamais versionner
.env
*.pem
*.key

# Copie locale du core Dolibarr (obtenue via docker cp, régénérable)
dolibarr-source/

# Sauvegardes de base de données / données de test
*.sql.gz
*.tar.gz
db_backup*

# Docker
*.log

# IDE
.vscode/
.idea/
*.swp

# OS
.DS_Store
Thumbs.db
Desktop.ini

# Dépendances si tu ajoutes du JS/build côté module plus tard
node_modules/
vendor/
```

### 6.4 Workflow entre tes deux stations

```bash
# Première fois (station A) :
git init
git add .
git commit -m "Setup environnement dev Dolibarr + squelette module"
git remote add origin <url-de-ton-repo>   # GitHub, GitLab, ou même un repo privé Bitbucket
git push -u origin main

# Sur la station B (première fois) :
git clone <url-de-ton-repo>
cd dolibarr-dev
cp .env.example .env   # puis éditer avec les valeurs locales
docker compose up -d

# Au quotidien, sur n'importe quelle station :
git pull                     # récupérer le travail fait sur l'autre poste
# ... tu codes dans custom-modules/ ...
git add custom-modules/
git commit -m "Ajout onglet infos client"
git push
```

**Un point important** : utilise un repo **privé** (GitHub/GitLab gratuit en privé), pas public — même en ayant bien géré le `.gitignore`, le code appartient au client (sauf accord contraire sur la revente vue plus tôt), donc pas de repo public par défaut.

---

## 7. Commandes utiles au quotidien

| Action | Commande |
|---|---|
| Démarrer | `docker compose up -d` |
| Arrêter | `docker compose stop` |
| Arrêter et supprimer (garde les volumes) | `docker compose down` |
| Voir les logs | `docker compose logs -f dolibarr` |
| Accéder au shell du conteneur | `docker compose exec dolibarr bash` |
| Accéder à MariaDB | `docker compose exec mariadb mysql -u dolibarr -p dolibarr` |

---

## 8. Points d'attention

- Le dossier `./custom-modules` (monté sur `/var/www/html/custom`) est l'endroit où développer ton module — les fichiers restent en local, éditables directement depuis ton IDE, même si Dolibarr tourne dans Docker.
- Pense à versionner ce dossier avec Git dès le début (facilite aussi la reprise sur la station principale).
- La version `dolibarr/dolibarr:latest` suit la dernière version stable. Si le client utilise une version spécifique (ex: 19.0, 20.0), fixe le tag dans le `docker-compose.yml` (`image: dolibarr/dolibarr:20.0`) pour rester iso avec sa production.
