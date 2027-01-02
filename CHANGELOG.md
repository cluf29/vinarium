# Changelog

Alle nennenswerten Änderungen an diesem Projekt werden in dieser Datei dokumentiert.

Das Format basiert auf [Keep a Changelog](https://keepachangelog.com/de/1.0.0/),
und dieses Projekt folgt [Semantic Versioning](https://semver.org/lang/de/).

## [Unreleased]

## [0.12.1] - 2027-01-02

### Changed
- **Métadonnées App Store** : `appinfo/info.xml` termine le rebrand du fork hérité de l'amont — auteur `cluf29` (`lsalamin@proton.me`, `https://github.com/cluf29`), lien de don `https://revolut.me/lucasp1e`, les 5 captures pointent sur celles du fork (`raw.githubusercontent.com/cluf29/vinarium/develop/screenshots/`), et les champs localisés sont complets : anglais par défaut (`summary` et `description` traduits, mention « Fork of Vinarium (cpcMomentum) ») et français (`lang="fr"`). Ordre des éléments aligné sur le XSD `info.xsd` (`screenshot` avant `donation`, `php` avant `nextcloud` dans `dependencies`), sans changement de valeurs.

## [0.12.0] - 2027-01-02

### Changed
- **Nouvel identifiant d'application `vinarium_app`** : l'application utilise désormais l'identifiant `vinarium_app` (nom affiché `Vinarium`) afin de pouvoir être publiée sur le Nextcloud App Store, où l'identifiant `vinarium` est déjà utilisé en amont. Les URL deviennent `/index.php/apps/vinarium_app/…` ; les tables `vinarium_*` et les données existantes sont conservées sans migration.

## [0.11.1] - 2027-01-02

### Fixed
- **Partages de cave conservés après suppression d'une cave** : un partage porte sur l'espace de données du propriétaire, pas sur une cave précise ; lors de la suppression de la cave qui portait le partage (la plus ancienne du propriétaire), les lignes sont rattachées à la plus ancienne cave restante dans la même transaction. Le partagé garde l'accès à ses données et le propriétaire voit toujours le partage. La suppression verrouille les caves du propriétaire pour éviter qu'une suppression concurrente ne recrée un orphelin ; la dernière cave reste refusée en 400. La migration 000113 répare les partages déjà orphelins à partir du journal de synchronisation (rattachement à la cave restante, doublons regroupés, lignes irrécupérables supprimées).

## [0.11.0] - 2027-01-01

### Added
- **Concepteur de cave — unités de rangement typées** : nouvelle colonne `vinarium_shelf.kind` (migration 000112, valeurs `fridge` | `shelf` | `other`, défaut `shelf`) exposée par l'entité `Shelf` dans l'API et dans le payload de synchronisation `shelf`. Les routes `POST /api/v1/cellar/shelves`, `POST /api/v1/cellars/{id}/shelves` et `PATCH /api/v1/cellar/shelves/{id}` acceptent `kind` (valeur invalide → 400) ; `PATCH` accepte aussi une modification du seul type. Les étagères existantes restent `shelf`.
- **Assistant de création repensé** : étape 1 avec choix du type (frigo, étagère, autre) et proposition de nom par défaut localisé, numéroté par type dans la cave et modifiable ; étape 2 avec dimensions (1–10 niveaux, 1–30 bouteilles par niveau), option double profondeur, aperçu visuel en direct et section « Avancé » repliable (nombre de casiers 1–20 et éditeur par niveau) ; création par défaut avec 1 casier ; résumé avec le type.
- **Affichage** : icône par type et dimensions (`6 × 6 · 36 places`) sur les onglets d'étagères et l'en-tête de l'unité active ; la grille existante reste inchangée.

## [0.10.0] - 2027-01-01

### Added
- **Plusieurs caves par utilisateur** : nouvelle API `/api/v1/cellars` — `GET` (liste des caves du propriétaire de données, plus ancienne d'abord, avec `id`, `uuid`, `name`, `currency`, `location`, `createdAt`), `POST` (nom, devise et localisation facultatifs, étagère par défaut créée avec les mêmes réglages que la cave initiale), `GET /cellars/{id}` (même forme que `GET /cellar`), `PATCH /cellars/{id}` (nom, devise et localisation ; chaîne vide ou `null` efface la localisation) et `DELETE /cellars/{id}` (204 ; 400 si c'est la dernière cave du propriétaire ; les bouteilles de la cave passent en parkzone). Nouvelle route `POST /cellars/{id}/shelves` pour créer une étagère dans une cave donnée. Les routes existantes `GET/POST/PATCH /api/v1/cellar` et `POST /api/v1/cellar/shelves` restent compatibles et ciblent la cave la plus ancienne ; `PATCH /api/v1/cellar` accepte aussi `currency` et `location`.
- **Devise et localisation par cave** : migration 000111 ajoutant `vinarium_cellar.currency` (code ISO à 3 lettres en majuscules, `EUR` par défaut) et `vinarium_cellar.location` (texte facultatif, 255 caractères max). Les deux champs sont exposés par l'entité `Cellar`, donc dans les réponses API et dans le payload de synchronisation `cellar` ; le journal de synchronisation enregistre les créations, modifications et suppressions de caves. Le partage reste au niveau de l'espace de données (toutes les caves du propriétaire).
- **Sélecteur de cave** : dans l'en-tête de la vue cave, liste des caves avec nom, localisation et devise ; le choix est mémorisé dans `localStorage` (`vinarium.activeCellarId`) et le chargement utilise `/cellars/{id}` avec repli sur la première cave si l'identifiant mémorisé n'existe plus. Dialogue de création/édition (nom, localisation, devise) et suppression avec confirmation, masquée lorsqu'il n'y a qu'une seule cave.
- **Devise par défaut des achats** : l'assistant d'achat et l'édition d'un achat utilisent la devise de la cave sélectionnée par défaut (toujours modifiable achat par achat) ; les options de devise incluent la devise de la cave même hors liste standard.

## [0.9.2] - 2027-01-01

### Added
- **API — renommage de la cave** : `PATCH /api/v1/cellar` avec `{"name": "…"}` renomme la cave active de l'utilisateur (y compris une cave partagée) et renvoie la cave mise à jour. Un nom vide ou de plus de 255 caractères est refusé en 400, l'absence de cave renvoie 404 ; une entrée `cellar`/`update` est ajoutée au journal de synchronisation pour l'application Android. Aucun changement de l'interface web.
- **Libellés de casiers par défaut** : les libellés français `Casier N` créés par l'application Android sont désormais reconnus comme libellés par défaut, au même titre que les libellés localisés et les anciens `Fach N` (prochain numéro et renumérotation après suppression).

## [0.9.1] - 2027-01-01

### Fixed
- **Noms par défaut localisés** : la cave par défaut (« Mein Weinkeller »), l'étagère par défaut (« Regal 1 ») et les libellés de compartiments par défaut (« Fach N ») sont désormais traduits dans la langue de l'utilisateur Nextcloud — par exemple « Ma cave à vin », « Étagère 1 », « Compartiment 1 » en français et « My wine cellar », « Shelf 1 », « Compartment 1 » en anglais. La renumérotation après suppression reconnaît les libellés localisés ainsi que les anciens libellés allemands `Fach N` déjà en base ; les caves existantes ne sont pas migrées.

## [0.9.0] - 2026-12-31

### Added
- **Recherche en ligne par code-barres (Open Food Facts)** : bouton explicite « Online suchen » à côté du champ code-barres dans les trois formulaires (assistant vin, assistant achat, édition d'un vin). Actif uniquement pour un code EAN-8, UPC-A, EAN-13 ou ITF-14 valide ; un clic unique interroge `GET /api/v1/barcode/lookup?code=…` et préremplit le nom du vin, la marque (nouveau producteur dans les assistants) et la couleur suggérée. Aucun appel automatique, saisie manuelle toujours possible.
- **Service de recherche** `BarcodeLookupService` : requête HTTPS uniquement vers `world.openfoodfacts.org` avec liste de champs limitée, délai de 10 s, `User-Agent` identifiable (`Vinarium/<version> (Nextcloud; …)`), réponse normalisée (`found`, `name`, `brands`, `categories`, `color`, `imageUrl` HTTPS uniquement, `code`), code invalide en 400, Open Food Facts injoignable en 502, code inconnu (`status != 1` ou HTTP 404) en `found=false`. Ni le code-barres ni la réponse ne sont journalisés.

## [0.8.2] - 2026-12-31

### Added
- **Fenêtre « Nouveautés »** : `whatsnew/whatsnew.json` documente désormais les versions du fork — 0.7.0 (partage de cave, scan EAN, traduction française), 0.7.2 (thème sombre), 0.8.0 (application Android et synchronisation Nextcloud) et 0.8.2 (ce panneau) — en allemand, anglais et français. Le panneau « Nouveautés » (en bas à gauche) et le popup après mise à jour puisent dans ce catalogue local servi par l'app.

## [0.8.1] - 2026-12-31

### Fixed
- **Sync — contrôle de propriétaire** : les entités de structure (`shelf`, `compartment`, `level`, `slot`) sont chargées via une requête filtrée sur le propriétaire de la cave ; une entrée visant une ligne d'un autre propriétaire est exposée comme suppression (`data: null`).
- **Collision d'uuid inter-utilisateurs** : une création avec un `uuid` déjà utilisé (y compris `bottleUuids` et dégustations) renvoie une erreur 400 « UUID already in use » au lieu d'une erreur serveur, sans révéler ni écraser l'entité existante.
- **Dégustations** : un `tastedAt` non scalaire (tableau, objet) est rejeté en 400 au lieu de provoquer une erreur 500.
- **Achats** : la création d'un achat et de ses bouteilles est atomique (transaction commune) ; un échec ne laisse plus d'achat sans bouteilles.

## [0.8.0] - 2026-12-31

### Added
- **API de synchronisation mobile** : uuid v4 stable sur les onze entités synchronisées (`cellar`, `shelf`, `compartment`, `level`, `slot`, `producer`, `wine`, `vintage`, `purchase`, `bottle`, `tasting`) et journal `vinarium_sync_log` alimenté à chaque création, modification et suppression.
- **Endpoint delta** `GET /api/v1/sync/changes?since=&limit=` (pagination par curseur, `since=0` = état initial complet) avec sérialisation des entités et `null` pour les suppressions.
- **Créations idempotentes par uuid client** sur les producteurs, vins, millésimes, achats (avec `bottleUuids` optionnel), dégustations et consommation d'une bouteille : un uuid déjà connu du propriétaire renvoie l'entité existante en HTTP 200.
- **Photos de dégustation** : lecture du binaire via `GET /api/v1/tastings/{id}/photo/{fileId}` ; les changements de photos d'étiquette et de dégustation sont journalisés.
- Migration 000110 : ajout des colonnes `uuid` (index unique) et remplissage rétroactif des lignes existantes, création de la table `vinarium_sync_log` et amorçage par des entrées `create`.

## [0.7.2] - 2026-12-28

### Fixed
- **Compatibilité thème sombre Nextcloud** : cartes, champs, onglets, puces de statut et bandeaux d'erreur utilisent les variables de thème Nextcloud, lisibles en clair comme en sombre ; les couleurs de vin, étiquettes et photos restent inchangées.
- **Mobile** : marge gauche des vues sous 1024 px pour dégager le bouton de navigation Nextcloud.

## [0.7.1] - 2026-12-27

### Fixed
- **Partage de cave** : le texte du dialogue annonce désormais la portée réelle du partage (accès complet en lecture/écriture : bouteilles, vins, étagères, dégustations et export CSV), dans les cinq catalogues.
- **Bornes d'entrée** : maximum 50 compartiments par étagère, 100 étagères par cave, requête de recherche limitée à 200 caractères, maximum 20 photos par dégustation.
- **Partage** : refus d'accorder l'accès à un utilisateur qui possède déjà sa propre cave (le partage serait sans effet) ; les partages dont le propriétaire n'existe plus sont ignorés.
- **Photos de dégustation** : suppression refusée (404) pour un fichier n'appartenant pas à la dégustation.
- Nettoyage : gestionnaire d'exception mort retiré de `ProducerController`.

### Documentation
- README : le partage de cave donne un contrôle complet (suppression et export compris) ; aucun rôle lecture seule.

## [0.7.0] - 2026-12-27

Fork `cluf29/vinarium` (cave-a-vin) — première version du fork.

### Added
- **Cave partagée en écriture** : le propriétaire peut accorder l'accès à sa cave à un autre utilisateur Nextcloud via l'interface (table `vinarium_cellar_share`, modèle « effective owner »). Un utilisateur sans cave propre agit dans le contexte du propriétaire ; les endpoints de partage restent réservés au propriétaire réel.
- **Scan EAN à la caméra** (`BarcodeDetector` natif, repli saisie manuelle) dans les assistants d'achat/vin et l'édition ; présélection locale d'un vin existant par code-barres.
- **Traduction française** complète (`l10n/fr.json`, `l10n/fr.js`).

### Security
- Bornes d'entrée : `quantity` (1–500), géométrie des étagères (niveaux, colonnes, slots), `offset` d'activité, longueur des champs texte, `createDefaultCellar()` idempotent.
- Export CSV : préfixe `'` sur les cellules à formule.
- Upload dégustation : pré-contrôle de taille avant lecture.
- Migration 000103 : suppression de l'effacement global et du seed `User01`.
- `website`/`referenceUrl` : validation `http(s)://` et longueur.
- Photos : noms aléatoires (`random_bytes`), GIF retiré de l'allowlist.
- 404 au lieu de 403 pour les identifiants d'autrui (pas d'énumération).
- Dépendances JS : overrides axios/semver/ws/cross-spawn/glob/minimatch, `npm audit` à 0, bundle reconstruit.

### Changed
- Retrait de `appinfo/signature.json` (fork non signé par l'App Store).
- Métadonnées de l'app en français (résumé/description, dépôt du fork).

### Changed
- Wartung: nc-app-tooling 1.31.0.
- Wartung: nc-app-tooling 1.30.0

## [0.6.0] - 2026-11-26

### Added
- Eigene Sprachkataloge für **„Deutsch (Förmlich: Sie)“** und **„English (UK)“**. Bisher fiel Nextcloud bei diesen Spracheinstellungen auf die Browsersprache zurück. Die Sie-Fassung spricht in allen Texten mit Anrede förmlich an (#334)

### Fixed
- Der **CSV-Export** (`GET /api/v1/export/csv`, bisher ohne Schaltfläche in der Oberfläche) bricht nicht mehr mit einem Serverfehler ab. Die Unterabfrage für die höchste Bewertung pro Flasche wurde wie ein Spaltenname behandelt und machte die Abfrage ungültig (#349)
- Die Spaltenköpfe des CSV-Exports erscheinen in der Sprache des Nutzers statt immer auf Deutsch (#356)
- „Heute“ ist jetzt der Kalendertag in der Zeitzone des Nutzers statt in UTC. Zwischen Mitternacht und 1 bzw. 2 Uhr wurde bisher der Vortag vorbelegt (Verschenken, Verloren, Kauf), und Verkostungsstatistik und „Bald trinken“ zählten zum falschen Monat oder Jahr (#339)
- Der Typecheck prüft jetzt auch die `.vue`-Dateien (`vue-tsc`). 13 dabei gefundene Typfehler sind behoben, ohne sichtbare Änderung (#316)
- Fünf Integrationstests übergaben `VintageService` einen Parameter zu wenig und scheiterten gegen eine echte Nextcloud (#354)

### Changed
- CI: Design-Check des gemeinsamen Design-Systems der App-Flotte (`npm run design:check`), dazu `docs/design-system.md` (#343)
- CI: Kompatibilitätsprüfung über den geteilten Workflow aus nc-app-tooling v1.21.0; `nc-app-tooling` auf v1.25.0
- Arbeitsdokumente und HTML-Mockups aus `docs/` sind nicht mehr im Repository

### Security
- Abhängigkeiten aktualisiert, alle hohen Dependabot-Warnungen geschlossen: `vue` 3.5.46, `vue-router` 4.6.5, `linkifyjs` 4.4.0, `cropperjs` 1.7.0; in der Entwicklung `vite` 8.4.0, `vitest` 4.1.12, `happy-dom` 21.0.4, `eslint` 10.15.0, `nextcloud/ocp` 34.0.6 sowie transitiv `follow-redirects`, `source-map-js`, `dompurify` und weitere (#360)

## [0.5.5] - 2026-10-04

### Added
- Menüeintrag **„Neuerungen“** links unten: öffnet das „Was ist neu?“-Fenster jederzeit mit allen bisherigen Neuerungen, nach Version gruppiert. Nachlesen quittiert nichts, das automatische Fenster nach einem Update bleibt unverändert (#298)
- Währung **AUD** (Australischer Dollar) beim Erfassen und Bearbeiten eines Kaufs (#294)

### Changed
- Fehlermeldungen laufen über einen gemeinsamen Helfer statt über `catch (e: any)`. Beim Hochladen eines Etikett-Fotos erscheint jetzt die Meldung des Servers statt „Request failed with status code 400“. ESLint verbietet `any` nun als Fehler (#232)
- Build: `appName` und `appVersion` für `@nextcloud/vue` kommen jetzt aus `package.json` (App-ID `vinarium`) und `appinfo/info.xml` statt aus festen Werten (`VINARIUM`, `0.1.0`). Heute ohne sichtbare Wirkung, verhindert aber „VINARIUM 0.1.0“ in einem späteren Einstellungsdialog (#301)
- Die Schema-Prüfung der `whatsnew.json` läuft jetzt zentral über `nc-whatsnew-check` aus nc-app-tooling v1.17.0 (`npm run whatsnew:check`, in der node-CI). Der PHP-Test prüft nur noch das App-Eigene: bekannte Symbole und kein `plus`-Feld (#296, nc-app-tooling#27)
- CI: Die Ableitung der getesteten `nextcloud/ocp`-Versionen nutzt jetzt die geteilte Composite Action `ocp-versionen@v1.17.0` aus nc-app-tooling statt einer eigenen Kopie im Workflow. Verhalten unverändert, auch der harte Abbruch bei einer Packagist-unbekannten Version (#295, nc-app-tooling#28)
- `@nextcloud/vue` 9.11.0 (innerhalb der Spanne `<9.12.0`), `vite` 8.3.1, `sass` 1.105.0 (#300)
- Abhängigkeiten aktualisiert: `vue` 3.5.43, `eslint` 10.11.0, `nextcloud/ocp` 34.0.4
- `@nextcloud/vue` ist jetzt auch in `package.json` auf `>=9.6.0 <9.12.0` begrenzt, nicht mehr nur über das Lockfile. Ab 9.12 zieht die Bibliothek über eine von Vinarium nicht genutzte Upload-Komponente `@nextcloud/files/upload` nach und der Build bricht; Dependabot überspringt diese Versionen jetzt, statt den Sprung wöchentlich erneut vorzuschlagen (#286)
- Kompatibilität bis **Nextcloud 35** (`max-version`). Geprüft auf einer echten NC-35-Instanz (35.0.0): Installation, Migrationen, App-Start und alle Ansichten (Dashboard, Bestand, Regal, Verkostungen) ohne Befund; die Unit-Suite läuft in der CI zusätzlich gegen `nextcloud/ocp` dev-master
- CI: Die PHPUnit-Matrix wählt die getesteten `nextcloud/ocp`-Versionen jetzt nach der PHP-Version des jeweiligen Jobs. NC 35 lässt PHP 8.2 fallen (`nextcloud/ocp` v35 verlangt `~8.3 || ~8.4 || ~8.5`), der 8.2-Job wäre sonst an einer Auflösung gescheitert, die gar nicht scheitern soll. Neuer Job für PHP 8.5; `php min-version` bleibt bei 8.2, weil eine App-Untergrenze auf einem NC-35-Server ohnehin nicht bindend ist und ein Anheben nur NC-32-bis-34-Nutzer aussperren würde (Muster aus contractmanager#414)
- Mindestversion auf **Nextcloud 33** angehoben (`min-version`; `max-version` bleibt 35). Ohne `<database>`-Deklaration begrenzt NC bei min-version 32 Bezeichnernamen auf die scharfen Oracle-11-Grenzen (30/27/22 Zeichen); seit NC 33 gilt stattdessen eine glatte 63 (nextcloud/server#51593), zudem korrigiert NC 33 die NOT-NULL-Boolean-Behandlung selbst. Oracle bleibt installierbar (kein `<database>`-Ausschluss). Preis: NC-32-Nutzer erhalten kein Update mehr; Produktivinstanzen laufen auf NC 34 (nc-app-tooling#15)

### Fixed
- Die Apache-2.0-Attribution des App-Symbols (mdi-grapes) wird jetzt mit ausgeliefert. Sie stand bisher in `THIRD_PARTY_NOTICES.md`, die beim Packen still herausfiel; jetzt steht sie in der `README.md`
- Dialog-Titel schweben nicht mehr über der Suchleiste der Nextcloud-Kopfzeile. Alle acht Dialoge benennen sich jetzt über ihre eigene Überschrift (`labelId` statt `name`); der Foto-Zuschnitt hat dafür eine sichtbare Überschrift bekommen (#314)
- Etikett-Foto: Ein Bildformat, das der Browser nicht anzeigen kann (z. B. HEIC vom iPhone in Chrome oder Firefox), führt nicht mehr zu einem leeren Zuschnitt-Fenster mit stumm scheiterndem „Übernehmen“. Stattdessen erscheint eine verständliche Meldung mit der Bitte um JPG oder PNG, und „Übernehmen“ bleibt gesperrt (#276)

### Security
- Transitive Abhängigkeiten auf gepatchte Versionen gehoben: `axios` 1.20.0, `brace-expansion` 2.1.7 / 5.0.12, `dompurify` 3.4.16. Schließt 17 Dependabot-Sicherheitshinweise, davon 9 mit hoher Einstufung (#306)

## [0.5.4] - 2026-09-21

### Added
- **„Was ist neu?"-Fenster** — nach einem Update zeigt Vinarium einmal je Nutzer und Version kurz, was sich geändert hat. Die Inhalte liegen als `whatsnew/whatsnew.json` im App-Paket, es wird nichts von fremden Servern nachgeladen. Wegklickbar per Knopf, X oder Escape; jeder Weg quittiert. Keine Kumulation über mehrere Versionen, kein Fenster bei einer Neuinstallation, und fällt etwas aus, bleibt das Fenster einfach aus (Fixes #284)

  > Beim Release beachten: Der Versions-Schlüssel in `whatsnew/whatsnew.json` muss der Version des Release entsprechen, sonst bleibt das Fenster stumm.

### Changed
- Abhängigkeiten aktualisiert: `vitest`, `nanoid`, `brace-expansion` sowie die composer-Entwicklungsabhängigkeiten. `@nextcloud/vue` bleibt bewusst auf 9.6.0 — ab 9.12 zieht die Bibliothek über eine von Vinarium nicht genutzte Upload-Komponente `@nextcloud/files`, `dialogs`, `webdav` und `sax` nach und sprengt damit das ausgelieferte Bundle (#280/#281)
- Werkzeugkette: `nc-app-tooling` auf v1.15.0 — erst diese Fassung lässt den neuen Ordner `whatsnew/` ins Release-Archiv
- CI-Actions aktualisiert (`setup-node` 7, `github-script` 9, canary v1.14.0)

## [0.5.3] - 2026-09-19

### Fixed
- **Etikettenfotos ließen sich nicht zuschneiden** — beim Hochladen eines Etiketts (Kauf-Wizard und Etikett-Bearbeitung) blieb der Zuschneide-Dialog leer, und „Übernehmen" scheiterte mit „Zuschneiden fehlgeschlagen". Betroffen war **jedes** Bildformat, nicht nur HEIC vom iPhone. Ursache: `vue-cropperjs` liefert nur ein CommonJS-Bundle ohne ESM-Entry; unter Vite 8 band der Default-Import an ein Nicht-Komponenten-Objekt, sodass die Cropper-Komponente nicht mountete und ihre Methode `getCroppedCanvas` fehlte. Der Default wird jetzt defensiv aufgelöst, unabhängig von der Interop-Form (Fixes #254)
- **Fehlende und fehlerhafte Übersetzungen** — 40 fehlende Übersetzungen ergänzt und drei kaputte Pluralschlüssel korrigiert (Fixes #243)

### Security
- `dompurify` auf 3.4.13 aktualisiert (#236)

### Changed
- Release-Hygiene: Dev-, Test- und Konfigurationsdateien werden über `.gitattributes export-ignore` aus dem ausgelieferten Archiv gehalten; die Apache-2.0-Attribution (`THIRD_PARTY_NOTICES.md`) bleibt bewusst enthalten (#273)

## [0.5.2] - 2026-08-08

### Fixed
- **0.5.1 ließ sich nicht benutzen: die App rendert nicht** — jede Datumsausgabe warf `TypeError: (0, ns.default) is not a function`. Betroffen war `formatDate`, und die steckt im Dashboard und fünf weiteren Ansichten, darunter der Standardroute; sichtbar blieb ein leerer Inhaltsbereich. Ursache war der Bundler-Wechsel in 0.5.1: `@nextcloud/moment` liefert ein UMD-Bundle ohne eigenen `default`-Export, und Vite 8 (Rolldown) greift bei solchen Paketen im Bibliotheks-Build direkt auf `.default` zu, wo Vite 7 zuvor einen Auspack-Helfer eingefügt hatte. `formatDate` kommt jetzt ohne die Bibliothek aus: für ein ISO-Datum als TT.MM.JJJJ genügen ein Muster und eine Kalenderprüfung über UTC. Damit hängt die Funktion an keiner Bundler-Interop mehr, und das Bundle verliert die komplette moment-Sprachdatenbank, rund 132 KB (Fixes #233)

### Changed
- Vite bleibt auf 8. Ein Rückbau auf 7 war zwischenzeitlich erwogen und wieder verworfen: die Interop ist nicht generell defekt, sondern nur für UMD-Pakete ohne `default`. Für gewöhnliche CommonJS-Pakete setzt der eingefügte Helfer `default` korrekt auf `module.exports`, nachgewiesen an `@nextcloud/event-bus`
- `@nextcloud/moment` als Abhängigkeit entfernt

## [0.5.1] - 2026-08-04

### Added
- **Etikett mit Vorder- und Rückseite** — das Etikettenfoto hängt jetzt am Jahrgang statt an der einzelnen Flasche, und es lassen sich zwei Seiten hinterlegen. Die Rückseite trägt in der Praxis Rebsorten, Lage und Abfüller. Bestehende Flaschenfotos wandern als Vorderseite mit; tragen mehrere Flaschen eines Jahrgangs unterschiedliche Fotos, gewinnt die zuerst aufgenommene, keine Datei wird gelöscht (Fixes #190)
- **Etiketten frei zuschneiden** — das feste 3:4-Hochformat entfällt für Etiketten. Rückenetiketten sind oft anders proportioniert; ein erzwungenes Verhältnis schnitt dort Text weg. Verkostungsfotos behalten ihr Verhalten
- **Regal-Reihenfolge per Tastatur** — am aktiven Regal verschieben zwei Knöpfe es eine Position nach links oder rechts. Drag & Drop war bisher der einzige Weg und ist per Tastatur nicht bedienbar (Fixes #211)

### Fixed
- **Vue lief im ausgelieferten Produktionsbundle im Entwicklungsmodus** — ein pauschales `'process.env': {}` in der Vite-Konfiguration ließ `NODE_ENV` als `undefined` durchlaufen, wodurch Warnungen, Prop-Typprüfungen und Devtools-Hooks im Bundle landeten. Nach der Korrektur ist das Bundle rund 100 KB kleiner (gzip 472 → 438 KB)
- **Aktivitäts-Widget zeigte das Datum ohne Jahr** — Einträge aus verschiedenen Jahren waren nicht unterscheidbar, ein Datum in der Zukunft las sich wie ein Sortierfehler. Das Widget nutzt jetzt denselben Datums-Helfer wie die Vollansicht; im Frontend gibt es kein zweites Datumsformat mehr (Fixes #205)
- **Verwaiste Daten nach dem Löschen eines Benutzers** — nach `occ user:delete` blieben Keller- und Weindaten in der Datenbank liegen, über kein UI mehr erreichbar. Ein Listener räumt beide Besitzwurzeln transaktional ab (Fixes #212)
- Aktivitätslog: Die Sortierung „neueste zuerst" verließ sich bei Einträgen ohne Uhrzeit (Geschenk/Verlust) auf einen Zufall der `strcmp`-String-Länge statt auf eine benannte Regel; das Ergebnis bleibt gleich, aber ein künftiges ISO-`T` oder Sekundenbruchteile in einer Quelle würden die Reihenfolge nicht mehr still verschieben (Fixes #214)
- Der Kauf-Wizard lud dasselbe Etikettenfoto einmal pro Flasche hoch — bei sechs Flaschen sechs identische Dateien. Jetzt ein Upload an den Jahrgang

### Changed
- **Migration auf Vite 8** — der Bump scheiterte bisher an einem Laufzeitfehler (`process is not defined`). Ursache waren die esm-bundler-Builds von Vue, Pinia und Vue Router, die eine Ersetzung von `process.env.NODE_ENV` durch den Bundler voraussetzen (Fixes #182)
- `vinarium_vintage` erhält `photo_front_file_id` und `photo_back_file_id`; `vinarium_bottle.photo_file_id` entfällt. Zwei getrennte Migrationsschritte, damit ein Abbruch beim Übertragen die Quelldaten intakt lässt
- Neue Etikettenfotos liegen unter `Vinarium/labels/`; das bisherige Verzeichnis bleibt beim Ausliefern zugelassen, vorhandene Bilder werden nicht verschoben
- Die Foto-Endpunkte sind von `/bottles/{id}/photo` nach `/vintages/{id}/photo/{side}` gewandert
- Unit-Tests 80 → 115; neuer Workflow schließt referenzierte Issues beim Merge nach `develop` (Fixes #213, #216)
- Dependency-Updates: ws, fast-uri, fast-xml-parser, @babel/core, postcss, immutable, js-cookie

## [0.5.0] - 2026-08-02

### Added
- **Weine-Tab zeigt „Im Bestand" neben „Gekauft"** — bisher stand dort nur die Summe aller je gekauften Flaschen, entkorkte, verschenkte und verlorene wurden nie abgezogen. Wer 12 gekauft und eine getrunken hatte, sah weiterhin 12. Die neue Spalte zählt die tatsächlich im Keller liegenden Flaschen und ist visuell führend; die Kaufhistorie steht gedämpft daneben (Fixes #189)
- **Süße-Grad am Jahrgang** — neues optionales Feld (trocken / halbtrocken / lieblich / süß) an der Vintage, weil derselbe Wein je Jahrgang unterschiedlich ausgebaut sein kann. Erfassbar im Kauf-Wizard, im Jahrgangs-Edit und im Detail-Panel, filterbar im Bestand (auch als Deep-Link), angezeigt als Chip in Bestands- und Verkostungsliste (Fixes #89)
- **Eigener Anlage-Wizard für Weine ohne Kauf** — „+ Wein" im Weine-Tab öffnet einen dreistufigen Wizard (Weingut / Wein / Jahrgang, Jahrgang überspringbar). Für geschenkte Flaschen, Altbestand aus der Zeit vor der App oder eine Wunschliste (Fixes #137)
- **Regal-Reihenfolge per Drag & Drop** — Regale lassen sich über einen Griff im Tab umsortieren; die Reihenfolge wird atomar persistiert (Fixes #191)
- **Aktivitätslog unter `#/activity`** — vollständige chronologische Übersicht über Käufe, Verkostungen, Geschenke und Verluste, mit Filter nach Art und Zeitraum sowie „Mehr laden". Der Dashboard-Link „Aktivität alle ›" führt jetzt dorthin statt ersatzweise auf die Verkostungen (Fixes #92)

### Fixed
- Esc schließt Modals auch dann, wenn der Fokus in einem Eingabefeld steht (Fixes #176)
- `composer.lock` war nicht mehr deckungsgleich mit `composer.json`: `nextcloud/ocp` und `doctrine/dbal` fehlten, `composer install` brach ab und die PHP-Testsuite lief lokal nicht mehr
- Zähler in Tabs und Kopfzeile des Bestands blieben nach dem Anlegen oder Löschen von Stammdaten stehen, bis die Seite neu geladen wurde

### Changed
- Zusätzlicher Endpoint `GET /api/v1/vintages/stock` liefert die Bestandszahlen als Aggregat — bewusst nicht aus der bereits geladenen Flaschenliste berechnet, die gefiltert ist und dadurch stillschweigend zu wenig angezeigt hätte
- Neuer Endpoint `PUT /api/v1/cellar/{cellarId}/shelves/order` nimmt die vollständige Zielreihenfolge entgegen und nummeriert in einer Transaktion durch; fremde, fehlende oder doppelte IDs werden abgewiesen
- Neuer Endpoint `GET /api/v1/activity` aggregiert Käufe, Verkostungen und Flaschen-Status-Ereignisse

### Migration
- `vinarium_vintage.sweetness` (nullable VARCHAR(16)) wird ergänzt. Kein Backfill — „nicht angegeben" ist für jede bestehende Zeile die zutreffende Aussage

## [0.4.2] - 2026-07-06

### Added
- **Nextcloud 34 wird unterstützt** (max-version 33 → 34)
- **Dashboard-Volltextsuche** über Weingüter, Weine und Jahrgänge — Relevanz-sortiertes Dropdown mit Tastatursteuerung (⌘K, ↑↓, Enter, Esc), Klick springt in den Bestand; Jahrgang-Treffer zeigen die Flaschenzahl im Bestand (Fixes #103)
- **Bestand: Filter in der URL** — alle Filter (Farbe, Status, Jahrgang, Weingut, Trinkfenster) sind deep-link-fähig und überleben ein Neuladen; neuer Filter „Trinkfenster läuft bis" als Preset-Auswahl; Dashboard-Kachel „Bald trinken → alle" verlinkt direkt auf den passend gefilterten Bestand (Fixes #90)
- Spenden-Link (Ko-fi) in den App-Metadaten

### Changed
- Test- und CI-Härtung: stabilere Frontend-Tests (flushPromises statt nextTick), Typecheck-Fixtures repariert, Release-bewusstes Bot-Review, Dependabot auf Security-Updates reduziert

## [0.4.1] - 2026-06-19

### Added
- **„Würde ich wieder kaufen"-Flag** bei Verkostungen — eigenständiges Empfehlungs-Signal (ja / nein / keine Angabe), unabhängig von der Bewertung; filigraner ✓/✗-Toggle im Entkork-Dialog, Badge im Verkostungs-Detail (Fixes #143)

### Fixed
- Kauf-Wizard Schritt 4: irreführendes Button-Label „📷 Foto aufnehmen" → „Foto hinzufügen" (am Desktop ist es ein Datei-Upload), konsistent mit den übrigen Foto-Buttons (Fixes #142)
- `l10n/de.json` und `l10n/en.json` waren durch ein gerades Anführungszeichen kein valides JSON — auf deutsches schließendes Anführungszeichen korrigiert (Fixes #146)
- CI: Bot-Review nutzt die korrekte PR-Nummer und eine breitere Lese-Allowlist

## [0.4.0] - 2026-06-11

Großes UI-Redesign über alle Ansichten („v4-Konzept") plus neue Detail- und Foto-Funktionen.

### Added
- **Dashboard-Redesign** — Bestand-Hero mit Farb-Verteilung, „Bald trinken"-Vorschläge anhand des Trinkfensters, „Top & Flop" (beste/schlechteste Bewertung pro Wein × Jahrgang) und Aktivitäts-Feed (Fixes #94, #99, #91)
- **Bestand komplett neu** — fünf flache Sub-Tabs (Flaschen · Weingüter · Weine · Käufe), v4-Kartentabellen mit Bewertungs-Spalte und Weingut-Filter (Fixes #111, #113, #114, #115)
- **Wein × Jahrgang** — der Weine-Tab zeigt Weine gruppiert mit ihren Jahrgängen und einer farbigen **Trinkfenster-Pille**; der separate Jahrgänge-Tab entfällt (Fixes #132)
- **Käufe** in den Stammdaten editier- und löschbar (CRUD-Konsistenz) (Fixes #116)
- **Flaschen-Detail-Modal** mit fünf Reitern (Flasche · Weingut · Wein · Jahrgang · Kauf) und Vor/Zurück-Navigation samt Tastatursteuerung (Fixes #131)
- **Etiketten-Fotos** — direkt beim Einlegen ins Regal aufnehmen, als Hintergrund im Regal-Slot anzeigen, jahrgangsweit geteilt mit Zuschnitt (Fixes #117, #118, #127, #128)
- **Verkostungen-Redesign** — Vier-KPI-Reihe und Bewertungs-Balken in der Tabelle (Fixes #97)
- **Weinkeller/Regal-Redesign** — links angeheftete Parkzone und gedämpfte Slot-Farben (Fixes #96)
- Kauf-Wizard: **Händler-Autocomplete** aus bestehenden Käufen (Fixes #86)
- Fächer werden beim Löschen automatisch neu durchnummeriert (Fixes #105)

### Changed
- Kauf-Wizard: Notiz-/Beschreibungsfelder klarer beschriftet (Cuvée vs. Jahrgang) (Fixes #87)
- App-Store-Screenshots auf den neuen v4-Stand aktualisiert

### Fixed
- Verkostungs-Datum erlaubt keine Zukunft mehr (Fixes #85)
- Tabellenkopf im Bestand bleibt korrekt sticky (Fixes #112)
- Foto rendert nicht (CSRF) plus zwei Layout-Bugs im Detail-Panel (Fixes #126)
- Diverse Review-Fixes: CSV-Export gegen Formel-Injection abgesichert, durchgängige UTC-Zeitzonen-Behandlung, vollständige englische l10n

### Removed
- Eigenständige Weine-View — in den Bestand als Stammdaten-Tab gefaltet (Fixes #95)
- Jahrgänge-Tab — in den Wein × Jahrgang-View integriert (Fixes #132)

## [0.3.0] - 2026-05-20

### Added
- Flaschen **verschenken** und als **verloren** markieren — Verschenken erfasst Empfänger (mit Autosuggest aus früheren Empfängern), Datum und Anlass; Verloren erfasst Datum und Grund. Buttons im Regal-Detail und im Bestand (nur bei Flaschen im Bestand); beide geben den Slot frei. Dashboard um Zähler „Verschenkt" und „Verloren" erweitert (Fixes #66)
- **Regal-Kopfbereich als sticky Tab-Leiste** — Regale als Tabs (immer sichtbar), Regal per Klick auf den Tab umbenennen, ✕ mit Bestätigungsdialog, „+"-Tab zum Anlegen eines neuen Regals. Der Kopfbereich (inkl. Parkzone) bleibt beim Scrollen langer Regale sichtbar (Fixes #64, #70)
- **Fächer umbenennen** per Inline-Edit (Klick auf den Fach-Titel) (Fixes #73)
- **Sticky Header/Filter/Tabellenkopf** in der Bestands-Ansicht — bei langen Listen bleiben Überschrift, Filter und Spaltenköpfe sichtbar (Fixes #65)

### Changed
- **Kauf-Wizard persistiert erst beim Abschluss** — „Weiter" legt nichts mehr vorzeitig an, Vor/Zurück lässt alle Felder editierbar, „Abbrechen" hinterlässt keine Geister-Daten. Producer/Wein/Jahrgang/Kauf werden am Ende in einer Transaktion erstellt (Fixes #68)
- Bestands-Aktionen kompakt: gefüllter „Entkorken"-Button + ⋮-Menü für Verschenken/Verloren statt drei gestapelter Buttons
- `formatDate` in eine gemeinsame Utility ausgelagert (statt in vier Komponenten dupliziert)

### Fixed
- Datumsanzeige im **deutschen Format dd.mm.yyyy** statt US-Format MM/DD/YYYY (Fixes #67)
- PHPUnit-Suite an aktuelle Code-Signaturen angepasst — volle Suite wieder grün (Fixes #72)
- Backend-Status-Validierung für Verschenken/Verloren (nur Flaschen im Bestand, sonst HTTP 400)
- Diverse Robustheits-Fixes aus Code-Reviews: Race-Condition beim Click-to-Move im Regal, Dateigrößen-Prüfung vor Foto-Upload, Regalname auf DB-Limit (255) begrenzt, Event-Felder in der Bottle-Detail-Response, sichtbares Fehler-Feedback beim Zurücksetzen

## [0.2.0] - 2026-05-19

### Added
- Fächer eines Regals lassen sich nachträglich hinzufügen und löschen — „+ Fach hinzufügen"-Button am Ende eines Regals, ✕-Button pro Fach mit Bestätigungsdialog; Flaschen aus gelöschten Fächern landen in der Parkzone (Fixes #49)
- Cellar-View: Parkzone ist jetzt unabhängig vom Cellar immer sichtbar; das letzte Regal lässt sich löschen — die View fällt dann auf einen schlanken Empty-State zurück (Fixes #48)

### Changed
- Native Browser-`confirm()`-Dialoge ersetzt durch NC-styled `ConfirmDialog` (knallroter Delete-Button, NC-Look) — durchgängig in Wine-Picker, Bottle-Move, Shelf-Delete, Compartment-Delete (Fixes #50)
- `NcButton`-Migration `type` → `variant` an 21 Stellen: Primary-Buttons sind jetzt wieder NC-blau, Tertiary transparent — die visuelle Hierarchie war zuvor verloren gegangen (Fixes #55)
- Bessere Fehlermeldungen im `TastingDialog` und beim Bottle-Picker bei API-Fehlern statt stiller Fehlschläge (Fixes #41)
- App-Beschreibung in `info.xml` gestrafft

### Fixed
- `TastingService::consumeWithTasting()` ist jetzt atomar — Flasche und Verkostung werden in einer DB-Transaktion erstellt; schlägt die Verkostung fehl, wird der Flaschen-Status zurückgerollt (Fixes #36)
- `DoesNotExistException` in den neuen Compartment-Endpoints wird jetzt korrekt zu HTTP 404 statt 500

### Removed
- Toter Code: `consumeBottle()` aus API und Store entfernt (Fixes #37)
- Toter Code: ungenutzter Frontend-Wrapper `createDefaultCellar()` aus `api/cellar.ts`
- Standard-Regal-Button im Empty-State entfernt — Anlegepfad ist jetzt einheitlich der „+ Neues Regal"-Wizard

### Refactored
- `cssColorFor` in `src/utils/wineColors.ts` extrahiert (6 Aufrufer statt zuvor 2 dupliziert) (Fixes #39)
- `restoreBottle` als Store-Action ergänzt (Fixes #40)

### Compliance
- Apache-2.0-Attribution für `mdi-grapes` in `THIRD_PARTY_NOTICES.md` ergänzt (Fixes #38)

## [0.1.2] - 2026-05-18

### Added
- App Store Screenshots (Dashboard, Wines, Inventory, Tasting-Detail, Tastings)

## [0.1.1] - 2026-05-18

### Fixed
- l10n: JSON-Dateien hatten keinen `translations`-Wrapper → HTTP 500 für Nutzer mit EN-Locale
- l10n: ASCII-Anführungszeichen `"` statt typografischem `"` in l10n-Keys → JS-Syntaxfehler beim Laden
- NcModal: `name`-Prop in TastingDialog, TastingDetailModal, EntityEditModal und PurchaseWizardModal ergänzt (Accessibility)

## [0.1.0] - 2026-05-18

Erste offizielle Veröffentlichung — Weinverwaltung End-to-End.

### Added

**Datenbank + Backend**
- 10 DB-Tabellen via Migration (Cellar, Shelf, Compartment, Slot, Producer, Wine, Vintage, Purchase, Bottle, Tasting)
- 10 Entities + 10 QBMapper-Subklassen mit Owner-Queries
- CellarService: Default-Regal (234 Slots), Reconfigure mit Parkzonen-Migration
- ProducerService, WineService, VintageService: CRUD mit Ownership-Checks
- PurchaseService: CRUD + Bottle-Size-Validation
- BottleService: Bulk-Insert, Move (409 SlotOccupied), Swap, Consume, Restore, Filter (4-Table JOIN)
- TastingService: Create, Update, ConsumeWithTasting, List (denormalisiert), Detail-View
- DashboardService: Stats-Aggregation (Bestand, Farb-Verteilung, Bald-Trinken)
- ExportService: CSV-Export (UTF-8 BOM, Semikolon, denormalisiert)
- PhotoService: Foto-Upload in NC-Files (IRootFolder), Thumbnail via NC Preview API
- Foto-Upload für Flaschen (1 Foto) und Verkostungen (mehrere Fotos)

**REST-API**
- 40+ Endpoints unter `/api/v1/` (Producer, Wine, Vintage, Purchase, Bottle, Tasting, Cellar, Dashboard, Export, Photo)
- DataResponse mit HTTP-Status-Mapping (404/403/400/409/201/204)
- CSRF-Schutz auf allen mutierenden Endpoints

**Frontend**
- Vue 3 + TypeScript + Vite + Pinia
- PurchaseWizardModal: 4-Step-Wizard (Weingut → Wein → Jahrgang → Kauf)
  - Single-Action-Flow (Weiter = speichert + advanced)
  - Form zeigt Daten bei Auswahl eines bestehenden Eintrags
  - Deutsche Farblabels (Rot/Weiß/Rosé/Schaumwein/Dessertwein/Likörwein)
- WinesView: 4 Tabs (Weingüter/Weine/Jahrgänge/Käufe) mit Edit/Delete
- InventoryView: Flaschen-Tabelle mit Filter (Farbe/Status/Jahrgang), Foto-Upload, Flasche zurücksetzen
- SimpleShelfView: Regal-Ansicht mit HTML5 Drag & Drop + Bottle-Swap, Detail-Panel mit Split-View
  - Slots mit 2-Zeilen-Weinname + Jahrgang
  - Parkzone mit Wein-Labels
  - Slot-Labels menschenlesbar (Fach/Ebene/Platz)
  - Regal-Einstellungen: Ebenen/Spalten/Versatz konfigurieren
- TastingDialog: Bewertungs-Slider (0.5–10), Notizen, Anlass, Begleitung, Foto-Upload (mehrere)
- TastingsView: Chronologische Tabelle mit Foto-Badge, Entkorken direkt aus Liste
- TastingDetailModal: Detail-Ansicht mit Foto-Strip, Lightbox-Vollbild, verwandte Verkostungen
- DashboardView: 4 Stat-Widgets, Farb-Verteilung, Bald-Trinken, letzte Verkostungen, CSV-Export
- Entkorken-Funktion: Flasche öffnen + Verkostung in einem Schritt
- Weingut standalone erfassen (ohne Wizard)
- App-Icon: Weintraube (MDI `mdi-grapes`)

**Internationalisierung**
- Vollständige Zweisprachigkeit DE + EN

**Infrastruktur**
- Vue 3.5 + Composition API + TypeScript 5.7 + Vite 7.3
- @nextcloud/vue 9.6, @nextcloud/axios, @nextcloud/router
- Pinia Stores mit Optimistic Updates + Rollback
- 88 PHPUnit-Tests + 24 Vitest-Tests (112 gesamt)
- Pre-Commit-Hook für OCP-only API-Enforcement

[Unreleased]: https://github.com/cpcMomentum/vinarium/compare/v0.6.0...HEAD
[0.6.0]: https://github.com/cpcMomentum/vinarium/compare/v0.5.5...v0.6.0
[0.5.5]: https://github.com/cpcMomentum/vinarium/compare/v0.5.4...v0.5.5
[0.5.4]: https://github.com/cpcMomentum/vinarium/compare/v0.5.3...v0.5.4
[0.5.3]: https://github.com/cpcMomentum/vinarium/compare/v0.5.2...v0.5.3
[0.5.2]: https://github.com/cpcMomentum/vinarium/compare/v0.5.1...v0.5.2
[0.5.1]: https://github.com/cpcMomentum/vinarium/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/cpcMomentum/vinarium/compare/v0.4.2...v0.5.0
[0.4.2]: https://github.com/cpcMomentum/vinarium/compare/v0.4.1...v0.4.2
[0.4.1]: https://github.com/cpcMomentum/vinarium/compare/v0.4.0...v0.4.1
[0.4.0]: https://github.com/cpcMomentum/vinarium/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/cpcMomentum/vinarium/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/cpcMomentum/vinarium/compare/v0.1.2...v0.2.0
[0.1.2]: https://github.com/cpcMomentum/vinarium/compare/v0.1.1...v0.1.2
[0.1.1]: https://github.com/cpcMomentum/vinarium/compare/v0.1.0...v0.1.1
[0.1.0]: https://github.com/cpcMomentum/vinarium/releases/tag/v0.1.0
