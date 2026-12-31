# Vinarium — fork cave-a-vin

Fork de [cpcMomentum/vinarium](https://github.com/cpcMomentum/vinarium)
(AGPL-3.0-or-later) pour la gestion de cave à vin : application Nextcloud
privée (inventaire, emplacements, dégustations, scan code-barres, cave
partagée en écriture).

## Fonctionnalités

- Inventaire producteur → cuvée → millésime → achat → bouteilles.
- Emplacements cave → étagère → compartiment → niveau → emplacement
  (glisser-déposer).
- Journal de dégustation par bouteille (note, texte, photos, rachat),
  statistiques, flux d'activité.
- Recherche, filtres, export CSV.
- **Scan EAN à la caméra** dans les formulaires de bouteille/vin
  (`BarcodeDetector` natif, repli saisie manuelle ; 100 % local, aucun appel
  externe).
- **Recherche en ligne par code-barres** (Open Food Facts) à la demande,
  explicite et jamais automatique : préremplit nom, marque et couleur suggérée
  dans les assistants et l'édition d'un vin.
- **Interface française** en plus des catalogues amont (de, de_DE, en, en_GB).
- **API de synchronisation mobile** (contrat v1) : uuid stables sur les
  entités, journal `vinarium_sync_log`, endpoint delta
  `GET /api/v1/sync/changes?since=&limit=`, créations idempotentes par uuid
  client et lecture des photos de dégustation.
- **Cave partagée en écriture** : le propriétaire peut accorder l'accès
  complet à sa cave à un autre utilisateur Nextcloud (sans cave propre).
  Gestion dans l'interface (bouton « Partager la cave »). Un utilisateur qui
  possède déjà sa propre cave continue d'utiliser la sienne.
  Le partage donne un contrôle complet : consultation, ajout, modification et
  suppression des données (bouteilles, vins, étagères, dégustations) ainsi que
  l'export CSV. Il n'existe pas de rôle lecture seule.

## Différences avec l'amont

- Durcissement sécurité : bornes d'entrée, export CSV, pré-contrôle des
  uploads, migration 000103 sans effacement global, 404 au lieu de 403 pour
  les identifiants d'autrui, dépendances JS à jour (`npm audit` : 0).
- Traduction française complète.
- Scan EAN caméra (front, sans dépendance).
- Partage de cave (`vinarium_cellar_share`, modèle « effective owner » —
  voir `docs/` amont et les notes du projet cave-a-vin).
- `appinfo/signature.json` retiré : fork non signé par le Nextcloud App Store.

## Installation

Copier le dossier `vinarium/` dans `custom_apps` de l'instance, puis :

    docker exec -u www-data <conteneur> php occ app:enable vinarium

Playbook d'installation : `~/lus-ops/infra/ansible/home-lab/playbooks/nextcloud-vinarium-app.yml`.

## Développement

    composer install
    npm ci          # le lockfile pointe git+ssh://github.com/… ; en HTTPS :
                    # GIT_CONFIG_COUNT=1 \
                    # GIT_CONFIG_KEY_0=url.https://github.com/.insteadOf \
                    # GIT_CONFIG_VALUE_0=git@github.com: npm ci
    npm run build   # met à jour js/ et css/ (commités)

Vérifications (sur `agent-vth`, Node 24 + PHP 8.4) :

    vendor/bin/phpunit -c tests/phpunit.xml --testsuite unit
    npm test
    npm run lint
    npm run typecheck
    npm run l10n:check
    npx nc-schema-check
    npm audit --omit=dev

## Licence

AGPL-3.0-or-later, comme l'amont. Voir `LICENSE`.

### Drittanbieter-Hinweise

Das App-Symbol (`img/app.svg`, `img/app-dark.svg`) basiert auf dem Symbol `mdi-grapes` aus Material Design Icons.

- **Quelle:** Material Design Icons von Pictogrammers, https://pictogrammers.com/library/mdi/icon/grapes/
- **Lizenz:** Apache License 2.0, https://www.apache.org/licenses/LICENSE-2.0
- **Copyright:** Pictogrammers contributors
