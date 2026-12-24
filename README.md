# suitecrm-core

Ce dépôt fait partie de [la plateforme SuiteCRM](https://github.com/david-grosskost/suite-manager/blob/main/docs/plateforme.md) :
la page à lire en premier.

Socle commun des projets SuiteCRM : une image Docker de **SuiteCRM 8** en français
(Apache, PHP 8.4, pack de langue fr_FR), avec MariaDB et le cron, servie derrière le
[reverse-proxy](https://github.com/david-grosskost/reverse-proxy). Les compléments de
traduction et les formats français viennent de l'extension
[french-locale](https://github.com/david-grosskost/suitecrm-ext-french-locale), installée
d'office.

Les projets clients partent de l'image publiée par ce dépôt
([Image de base des projets clients](#image-de-base-des-projets-clients)).

## Prérequis

- Docker (Docker Desktop sous Windows et macOS)
- Git et make (Git Bash sous Windows)
- le [reverse-proxy](https://github.com/david-grosskost/reverse-proxy) installé et démarré

PHP et Composer ne sont pas nécessaires : ils tournent dans Docker.

## Installation

```bash
git clone https://github.com/david-grosskost/suitecrm-core.git
cd suitecrm-core
make app@install
```

Puis ouvrir https://suitecrm-core.dev.localhost. L'administrateur est `admin`, son
mot de passe est généré dans `.env.local`. Sur un serveur (demo, prod), ce mot de passe
ne sert qu'à la première connexion : SuiteCRM en demande aussitôt un nouveau.

## E-mails

En local et sur les démos, [Mailpit](https://mailpit.axllent.org) reçoit tous les
e-mails envoyés par SuiteCRM : aucun ne part vers une vraie boîte. À l'installation,
puis à chaque démarrage et avant le cron (`scripts/mail.php`) :

- tous les comptes sortants (système et utilisateurs) sont redirigés vers Mailpit ;
- toutes les boîtes de réception (IMAP) sont désactivées.

Une base copiée de la prod est donc neutralisée au démarrage. Pour l'importer,
arrêter d'abord l'application (`make app@stop`), puis redémarrer : le cron ne
tourne jamais sur une base non neutralisée.

| Environnement | Boîte de réception | Accès |
| --- | --- | --- |
| local | https://mail-suitecrm-core.dev.localhost | libre |
| demo | `https://mail-<APP_HOST>` | `demo` / choisi dans le suite-manager (seule son empreinte arrive : entrée `mailpit_password_hash` de « Créer une démo »), sinon `MAILPIT_PASSWORD` de `.env.local` |
| prod | pas de Mailpit | serveur d'envoi du client (voir ci-dessous) |

Chaque instance a son Mailpit et son mot de passe : une démo n'ouvre jamais la
boîte d'une autre.

En prod, les e-mails partent par le serveur d'envoi du client, réglé dans l'environnement
GitHub `production` de son dépôt (variables `SMTP_*`, secret `SMTP_PASSWORD`, voir la
documentation des workflows du devkit). À l'installation puis à chaque démarrage,
`scripts/smtp.php` l'applique au compte d'envoi « système » et à l'expéditeur des
notifications ; les comptes des utilisateurs et les boîtes de réception ne sont pas
touchés. Sans `SMTP_HOST`, l'administrateur règle l'envoi dans SuiteCRM.

## Mémoire

Chaque conteneur a une limite de mémoire, tenue par Docker : une instance qui s'emballe
est arrêtée à sa limite puis redémarrée, sans entraîner le reste du serveur (les autres
instances, le reverse proxy). Les valeurs par défaut viennent de la consommation de
`demo-core` au repos, avec de la marge pour une requête lourde (PHP : 512 Mo au plus) :

| Conteneur | Au repos | Limite par défaut | Réglage dans `.env.local` |
| --- | --- | --- | --- |
| app | 250 Mo | 1 Go | `APP_MEMORY_LIMIT` |
| cron | 70 Mo | 768 Mo | `CRON_MEMORY_LIMIT` |
| db | 300 Mo | 768 Mo | `DB_MEMORY_LIMIT` |
| mailpit (local, démos) | 10 Mo | 128 Mo | `MAILPIT_MEMORY_LIMIT` |

Une instance ne dépasse donc jamais 2,7 Go environ. Ces valeurs sont un **point de
départ**, mesuré sans utilisateurs réels : chaque requête en cours ajoute sa mémoire
(jusqu'à 512 Mo pour une requête lourde), et plusieurs en même temps peuvent dépasser la
limite de l'app. Dès qu'une instance a un vrai usage, surveiller :

```bash
docker stats --no-stream                                     # consommation actuelle
docker events --since 168h --until "$(date +%s)" --filter event=oom   # limites atteintes (7 jours)
```

Pour changer la limite d'une instance, ajouter la ligne dans son `.env.local` (ex.
`APP_MEMORY_LIMIT=2g` pour une prod chargée), puis la redémarrer.

## Extensions

Les extensions (modèle :
[suitecrm-extension-template](https://github.com/david-grosskost/suitecrm-extension-template))
sont des paquets Composer de type `suitecrm-extension`.

- **Catalogue** : celles que `composer.json` requiert sont construites au build de
  l'image en paquets pour le Chargeur de module — les mêmes zips que les extensions
  joignent à leurs releases (`scripts/extensions-catalog.php`, qui utilise
  suitecrm-devkit). Une extension non compatible avec la version de SuiteCRM de
  l'image (clé `suitecrm` de son `extension.json`) fait échouer le build.
- **Installation** : tout passe par **Administration › Chargeur de module**, seul
  endroit qui fait foi. À chaque démarrage, l'entrypoint (`scripts/packages.php sync`)
  dépose les paquets de l'image dans la liste des paquets disponibles et retire les
  versions précédentes qu'il y avait déposées. Il n'installe et ne désinstalle jamais
  rien de lui-même.
- **Mise à jour** : une extension déjà installée dont l'image apporte une version plus
  récente est mise à jour au démarrage, sans désinstallation : elle garde ses données,
  et son `database/install.php` ne tourne pas à nouveau (suitecrm-devkit).
- **Nouvelle instance** : les extensions de `extra.suitecrm.required-extensions` de
  `composer.json` (`upstream-fixes`, les correctifs de SuiteCRM lui-même, et
  `french-locale`, la langue et les formats français) sont installées d'office à
  l'installation, par `suitecrm-install`, avant que les préférences de l'administrateur
  soient alignées sur la configuration. Un administrateur peut les désinstaller ensuite.
- **En ligne de commande**, la même chose que les boutons du Chargeur :

  ```bash
  make extensions@list
  make extensions@install SLUGS="pwa login-background"
  make extensions@uninstall SLUGS="login-background"
  ```

- **Front (Angular)** : le module Angular déjà compilé d'une extension
  (`public/`, déclaré par son `config/extension.php`) va dans
  `extensions/<Nom>/public/` ; SuiteCRM le recopie dans `public/extensions/<Nom>/`
  en reconstruisant son cache, et le charge au démarrage de l'interface. Le front
  de SuiteCRM n'est jamais recompilé.
- **Scripts d'installation** : `database/install.php` d'une extension est lancé une
  fois, à son installation, après la réparation rapide ; `database/uninstall.php` à sa
  désinstallation, avant que ses fichiers soient retirés (réinstallée, elle s'installe
  de nouveau). Ils tournent dans SuiteCRM, en administrateur, par exemple pour écrire
  un panneau dans une mise en page de Studio, puis le retirer.
- **Données de démo** : `make db@seed` charge aussi les seeders des extensions
  actives (`database/seeders/<slug>/`, voir [database/README.md](database/README.md)).

Ajouter une extension au catalogue :

```bash
make composer@update PACKAGES=david-grosskost/suitecrm-ext-<slug>
```

après avoir déclaré son dépôt dans `repositories` et l'avoir mise dans
`require` de `composer.json`.

## Utilisateurs et logo

Pour préparer une démo : un administrateur par personne, et le logo du client.

```bash
make user@create USER_FIRST_NAME=Simon USER_LAST_NAME=Cyclo USER_EMAIL=simon@example.com
make logo@set FILE=/f/projects/cyclo-simon.png
```

- **`user@create`** crée un administrateur, ou le met à jour s'il existe déjà : on peut
  la relancer sans risque de doublon. L'identifiant de connexion est `prenom.nom`, en
  minuscules et sans accents (`simon.cyclo`, `jean-francois.dupont`), ou celui donné
  par `USER_NAME=…`. L'e-mail est obligatoire : SuiteCRM en a besoin pour un mot de
  passe oublié. Le mot de passe est demandé, masqué, deux fois. Laissé vide, un mot de
  passe **à usage unique** est généré et affiché : SuiteCRM demande d'en choisir un
  autre à la première connexion (celui d'un prospect).
- **`user@password-hash`** donne l'empreinte d'un mot de passe, sans le mot de passe
  lui-même. Pour le commercial des démos, le Suite Manager s'en charge (ci-dessous).
- **`logo@set`** pose le logo de l'instance, comme **Administration › Paramètres
  système** : une image PNG, JPEG ou GIF de 2 Mo au plus. Sous Git Bash, le disque `F:`
  s'écrit `/f/`. SuiteCRM vérifie l'image et la réenregistre, puis le cache des images
  du thème est vidé pour que le nouveau logo s'affiche.

Dans l'image, ce sont `scripts/user.php` et `scripts/logo.php`
(`/usr/local/share/suitecrm/`), que le workflow de création d'une démo appelle aussi
sur le serveur.

## Démos pour un client

Le **Suite Manager** crée et suit les démos
([Les démos](https://github.com/david-grosskost/suite-manager/blob/main/docs/demos.md)). Il lance
les workflows ci-dessous, qu'on peut aussi lancer à la main.

**Actions › Créer une démo › Run workflow** : le nom du client, les
extensions, le prospect, l'adresse du logo, les données de démo ou non. « Cyclo Simon »
donne `https://demo-cyclo-simon.david-grosskost.fr`, sur le VPS de l'environnement `demo`,
avec la dernière version publiée (ou le tag choisi dans « Use workflow from »).

- **Le commercial** y a un compte administrateur, le même partout. Il se règle dans le Suite
  Manager (**Projets › Configuration › Compte commercial des démos**), qui écrit l'empreinte
  du mot de passe dans le secret `SALES_PASSWORD_HASH`, et le reste dans les variables
  `SALES_FIRST_NAME`, `SALES_LAST_NAME`, `SALES_EMAIL` du dépôt.
- **Le prospect** a un mot de passe à usage unique. Le Suite Manager l'affiche une fois. Démo
  créée à la main : il est gardé sur le serveur, à lui transmettre :

  ```bash
  sudo -u deploy bash /srv/suitecrm/demo-cyclo-simon/server.sh prospect
  ```

- **Nouveau mot de passe pour le prospect** (ou autres extensions, autre logo) :
  **Actions › Reconfigurer une démo**, avec les mêmes valeurs qu'à la création. Rien n'est
  redéployé : les extensions déjà là restent, les administrateurs sont mis à jour, le
  prospect reçoit un nouveau mot de passe à usage unique (lu sur le serveur comme ci-dessus,
  ou choisi par le suite-manager, qui n'envoie que son empreinte), le logo est remplacé.
- **Ajouter des extensions**, sans rien changer d'autre : **Actions › Ajouter des
  extensions à une démo** (ou « Ajouter des extensions » du suite-manager). Seulement celles
  de l'image de la démo ; ni mot de passe, ni logo, ni données ne changent.
- **Mettre à jour**, sans perdre ce qui a été saisi : **Actions › Mettre à jour une démo**,
  vers une version plus récente. En cas d'échec, la démo est remise comme avant. Jamais
  `demo-core`, que chaque release met à jour.
- **Une démo en local**, avec ce que le prospect a saisi, pour reproduire un problème :
  `make app@install DATA=demo DEMO=atelier-martin` (« Installer en local » du suite-manager
  donne la commande complète, serveur compris). Workflow « Copie d'une démo pour le
  support », copie chiffrée pour ce PC, gardée un jour ; `make app@uninstall` ensuite.
- **Supprimer** : **Actions › Supprimer une démo**, avec le nom du client et, pour confirmer,
  celui de la démo (`demo-cyclo-simon`). Données comprises ; jamais `demo-core`.

Le détail est dans la documentation du devkit
([workflows](https://github.com/david-grosskost/suitecrm-devkit/blob/main/docs/workflows.md#démos-pour-un-client)).

## Clés des dépôts clients

**Actions › Autoriser une clé** (depuis `main`, lancé par le Suite Manager) autorise ou
retire la clé de déploiement d'un dépôt `suitecrm-client-<client>` sur les serveurs donnés,
avec la clé du core ; il attend l'approbation de David (environnement `servers`). Détail et
risques : [workflows du devkit](https://github.com/david-grosskost/suitecrm-devkit/blob/main/docs/workflows.md#clés-de-déploiement-des-clients).

## Image de base des projets clients

La prod d'un client a son propre dépôt (`suitecrm-client-<client>`, créé depuis
suitecrm-client-template) : son image part de celle du core
(`FROM ghcr.io/david-grosskost/suitecrm-core:<version>`) et n'y ajoute que ses versions des
extensions. L'image du core lui fournit pour cela, dans `/usr/local/share/suitecrm/build/` :
`extensions-catalog.php` (fabrique le catalogue des extensions du client),
`catalog-merge.php` (le fusionne avec celui du core : la version du client remplace celle du
core, les autres extensions restent) et `suitecrm-version`.

## Fichiers de l'instance

Les fichiers Compose (`compose.yaml` et ses variantes local, demo, prod), le modèle
`.env.local.example` et les commandes `db@seed`, `db@unseed`, `user@…`, `logo@set`,
`extensions@…` viennent du devkit (son dossier `instance/` et ses commandes), partagés avec
les projets clients : le core ne garde que son image (Dockerfile, scripts de l'image,
données de démo) et ses traductions. Les limites de mémoire ci-dessus se règlent donc dans
`.env.local`, jamais dans un fichier Compose du projet.

## Commandes

`make` seul liste toutes les commandes. Elles viennent de
[suitecrm-devkit](https://github.com/david-grosskost/suitecrm-devkit), installé par
Composer au premier lancement.

| Commande | Rôle |
| --- | --- |
| `make app@install` | Installation complète, relançable sans risque |
| `make app@start` / `app@stop` / `app@restart` | Démarrer, arrêter, redémarrer |
| `make app@status` / `app@logs` | État des conteneurs, logs (`SERVICE=cron`, `SERVICE=db`) |
| `make quality@lint` | Dockerfile, style PHP et scripts shell |
| `make quality@stan` | Analyse statique PHP |
| `make test@smoke` | SuiteCRM répond et l'administrateur peut se connecter |
| `make composer@update` | Mettre à jour les dépendances (`PACKAGES=…`) |
| `make user@create` | Créer ou mettre à jour un administrateur (voir ci-dessus) |
| `make user@password-hash` | Empreinte d'un mot de passe |
| `make logo@set` | Poser le logo de l'instance (`FILE=…`) |
| `make db@seed` / `db@unseed` | Charger les données de démo ; les retirer, et elles seules (`database/README.md`) |
| `make test@regression` | Parcourir les écrans principaux de l'instance locale |
| `make i18n@missing` | Lister les libellés encore en anglais (`lang/README.md`) |

## Journaux et erreurs PHP

Une erreur PHP fatale (fonction absente, mémoire épuisée…) est écrite une fois dans la sortie
de son conteneur : `make app@logs` (ou `docker logs <slug>-app`), et `SERVICE=cron` pour les
tâches planifiées. Les avertissements n'y sont pas, et les arguments des fonctions sont
retirés : ils peuvent contenir un mot de passe ou une fiche.

Une exception que l'interface de SuiteCRM 8 (Symfony) rattrape elle-même n'y est pas : elle
reste dans `logs/prod/`, dans les fichiers de l'application.

## Développer

- `main` est protégée : tout passe par une branche et une pull request.
- Branches : `feature/<id-ticket>/<description>` ou `fix/<id-ticket>/<description>`.
- Commits et titres de PR en [Conventional Commits](https://www.conventionalcommits.org/)
  (`feat: …`, `fix: …`), vérifiés par les hooks Git et la CI.
- Merge en **squash** : le titre de la PR devient le message du commit sur `main`.
- La CI doit être verte pour merger : format des commits, `make quality@lint`,
  `make quality@stan` et test de régression sur une instance neuve.

## Releases

[release-please](https://github.com/googleapis/release-please) tient à jour une PR
de release (version et `CHANGELOG.md`) à partir des commits. La merger crée le tag,
la release GitHub, publie l'image `ghcr.io/david-grosskost/suitecrm-core:<version>`, puis
déploie cette version sur `demo-core`.

Chaque lundi, deux contrôles de sécurité : **Scan** cherche les failles connues dans l'image
de la dernière release, **ZAP** regarde `demo-core` de l'extérieur. Un échec envoie un e-mail.
GitHub suspend ces tâches après 60 jours sans activité dans le dépôt : les réactiver dans
**Actions**.
