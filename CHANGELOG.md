# Versions

Les nouveautés de chaque version de belprise. Les numéros suivent [SemVer](https://semver.org/lang/fr/) : un changement du premier chiffre demande une réinstallation ou une opération manuelle, décrite ici.

## 3.3.1 — 23 décembre 2026

Corrections à la suite d'un audit de sécurité et de qualité.

- **Double authentification** : les codes faux sont désormais comptés par compte. Se reconnecter avec le mot de passe ne remet plus le compteur à zéro : le délai entre deux essais grandit jusqu'à 15 minutes, pour le super-administrateur comme pour les comptes des organisations. Un utilisateur qui se trompe une ou deux fois n'attend qu'une ou deux secondes.
- **Sessions** : reconnexion demandée au bout de 7 jours, même en cas d'activité (12 h pour le super-administrateur).
- **Avis par e-mail** : changer son mot de passe dans « Mon compte » envoie un avis ; changer d'adresse prévient l'ancienne adresse.
- **Mots de passe des liens et des transferts** : 8 caractères au moins pour les nouveaux (4 auparavant) ; ceux déjà posés restent valables.
- **HSTS** : l'assistant d'installation propose de l'activer quand l'adresse est en https.
- **Mise à jour** : `update.php` compare l'empreinte SHA-256 de l'archive (fichier `.sha256` placé à côté, ou `--sha256=`) et refuse une archive altérée avant toute modification.
- **Archivage automatique avec préavis** : 7 jours avant d'archiver une vidéo validée inactive depuis 6 mois, l'administrateur reçoit un e-mail qui la liste. La fiche de la vidéo affiche la date prévue et un bouton « Conserver » qui la garde telle quelle 6 mois de plus.
- **Version de lecture** : « Générer la version de lecture » ne supprime plus l'ancienne avant que la nouvelle soit prête. Si l'encodage échoue ou si la page est fermée, les clients continuent de lire l'ancienne.
- **Copie de la base avant chaque mise à jour du schéma** (`data/avant-migration-<n>.sqlite`, les 3 dernières gardées), y compris avec Docker.
- **Tableau de bord** : la dernière activité tient en un seul flux (vidéos et transferts, avec client et projet) au lieu de trois colonnes qui répétaient les mêmes événements. Sans quota, la tuile Stockage affiche le volume utilisé au lieu de « < 1 % ».
- **Révisions** : la recherche trouve aussi les révisions anciennes (elle s'arrêtait aux 500 plus récentes) ; un message prévient quand la liste est limitée.
- **Téléphone** : la liste des vidéos et celle des organisations s'affichent en cartes, sans texte coupé ; les filtres des vidéos se replient derrière « Filtres » et la zone de dépôt laisse place au bouton d'import ; les onglets des Réglages tiennent dans l'écran ; dans la revue du client, « Valider » et « Télécharger » viennent après le lecteur ; l'en-tête du super-administrateur ne déborde plus.
- **Accessibilité** : les marqueurs de révision ont une zone cliquable de 24 px ; la page Documentation du site n'a plus de cases à cocher sans libellé et ses blocs de code s'atteignent au clavier.
- **Documentation** : les commandes du guide d'installation donnent le numéro de la dernière version (elles citaient la 3.0.0).
- **Installation** : rien à faire, la base se met à jour toute seule. Les vidéos déjà en retard d'archivage reçoivent d'abord un préavis et ne sont archivées que 7 jours plus tard. Les sessions ouvertes avant la mise à jour comptent leurs 7 jours à partir de la mise à jour. Sur une installation existante en https, vérifiez que la configuration contient `'hsts' => true`.

## 3.3.0 — 23 décembre 2026

- **Parcours de l'administration simplifié** : moins de cartes et de boutons, des icônes, un fil d'Ariane client → projet → vidéo. La fiche d'un client montre ses projets et leurs vidéos sur une seule page ; ses couleurs, son texte d'accueil et son logo se règlent dans un panneau « Personnaliser ». Les actions rares ou définitives (archiver, supprimer, métadonnées…) passent dans un menu « ⋯ ».
- **Liste ou vignettes** pour les clients et les vidéos, liste par défaut ; le choix est gardé dans le navigateur. Les logos des clients sont plus grands, sur un fond blanc ou sombre choisi selon leur contraste.
- **Actions groupées** : cochez plusieurs clients, projets ou vidéos (les cases apparaissent au survol) pour les archiver ou les désarchiver d'un coup. Pour les vidéos, un récapitulatif dit avant de confirmer ce que l'archivage supprimera.
- **Clore les révisions** d'une vidéo terminée : le client ne voit plus que la vidéo (et le téléchargement s'il est autorisé), sans outils de révision, anciennes révisions ni validation. L'équipe garde tout ; « Rouvrir les révisions » revient en arrière.
- **Révisions** : la page s'ouvre sur les révisions « À faire ».
- **Liens** présentés sur une ligne (adresse, Copier, Ouvrir) ; le mot de passe, l'échéance et « Régénérer » se déplient avec le bouton de réglages. « Exporter les marqueurs » regroupe l'EDL et le XML pour Premiere.
- **Réglages** : Équipe, Organisation, Page de téléchargement et Mon compte sont réunis sous une seule entrée du menu, en onglets.
- **Encodage par utilisateur** : quand le super-administrateur autorise l'encodage sur le serveur, chaque Administrateur et Éditeur choisit « Navigateur » (par défaut) ou « Serveur » au bas de son menu.
- **Page vidéo du client** : le lecteur et ses révisions tiennent dans l'écran d'un ordinateur, sans défilement. Dans l'espace client, la bibliothèque est groupée par projet.
- **Couverture** : on choisit l'image en parcourant la version 720p, fluide même sur une vidéo longue ; elle est prise dans le master en pleine qualité. « Régénérer les miniatures » repart de cette image. Le master se lit par morceaux de 8 Mo dans l'administration (fini la lecture qui tourne en rond sur un hébergement mutualisé).
- **Sécurité** : au-delà de 20 adresses de lien inconnues en 10 minutes, la même connexion reçoit la page introuvable sur toutes les adresses de lien pendant 15 minutes, même valides.
- **Installation** : rien à faire, la base se met à jour toute seule. Si l'encodage sur le serveur était choisi, chaque utilisateur repasse par défaut sur « Navigateur » : choisissez « Serveur » au bas du menu pour le retrouver.

## 3.2.0 — 22 décembre 2026

- **Avis par e-mail des révisions** : l'administrateur et les éditeurs apprennent par e-mail ce que leurs clients ont écrit, répondu ou validé. Un seul e-mail groupé une heure après la première révision, ou un récapitulatif chaque matin à 8 h, ou rien : chacun choisit dans « Mon compte ». Les lecteurs et ce que fait l'équipe ne déclenchent rien ; la démo n'envoie rien.
- **Marqueurs pour Premiere Pro** : à côté de l'EDL pour DaVinci Resolve, « Premiere (XML) » exporte les révisions (toutes ou « à faire ») en marqueurs, au bon timecode, avec l'auteur et le statut. Dans Premiere : Fichier → Importer, puis cocher Marqueurs → « Copier-coller inclut les marqueurs de séquence », copier le plan noir « belprise — révisions » et le coller au début de votre séquence.
- **Qualité automatique** : le lecteur passe du 720p au master quand la connexion et l'écran le permettent (écran haute densité ou plein écran), et revient au 720p si la lecture se bloque. Rien de plus n'est encodé. Dans l'administration, « Qualité : Auto / 720p / Originale » remplace la case « Qualité originale ».
- **Timecode du 720p** : la version de lecture était décalée de 1 à 2 images par rapport au master (retard du son AAC dans le navigateur, images B avec FFmpeg). Les nouvelles versions de lecture sont justes ; pour corriger une version déjà en ligne, régénérez sa version de lecture.
- **Téléphone** : le menu de l'administration se replie derrière un bouton « Menu » ; les tableaux tiennent dans l'écran (colonnes secondaires masquées, révisions et équipe présentées en cartes) ; les commandes du lecteur tiennent sur une ligne ; cibles tactiles agrandies.
- **Lecteurs** (rôle) : les fiches s'affichent en lecture seule ; une section réservée à l'administrateur affiche « Page introuvable ».
- **Installation** : rien à faire, la base se met à jour toute seule. Les avis partent avec la tâche planifiée habituelle.

## 3.1.0 — 22 décembre 2026

**Transferts de fichiers** : envoyez des fichiers de toute sorte, ou un dossier entier, dans un lien qui expire tout seul au bout de 30 jours.

- **Envoyer** : glisser-déposer de fichiers ou de dossiers (arborescence conservée), jusqu'à 500 fichiers et plusieurs dizaines de Go, avec reprise après une coupure ; titre, message et mot de passe facultatifs. Le lien n'apparaît qu'une fois tout envoyé : vous le transmettez par vos propres moyens.
- **Télécharger** : pas de compte, pas d'aperçu, seulement les noms et les tailles ; chaque fichier à part (reprenable), ou tout en un ZIP préparé à la volée, sans attente (ZIP64 au-delà de 4 Go, noms accentués). Les fichiers sont toujours téléchargés, jamais ouverts dans le navigateur.
- **Suivre** : nombre de téléchargements, par transfert et par fichier ; « Repartir sur 30 jours » à tout moment avant l'échéance, sans limite ; nouveau lien ; suppression à la main.
- **Expiration** : la tâche planifiée efface les fichiers au bout de 30 jours. Le lien affiche alors « Ce lien a expiré » pendant 90 jours, puis la page introuvable habituelle.
- **Page de téléchargement** à vos couleurs, la même pour tous les envois : logo, couleurs, texte d'accueil, liens vers votre site et vos réseaux sociaux ; fond de couleur, d'image ou de **vidéo** (1080p H.264 sans son, préparée dans le navigateur ou sur le serveur, image fixe sur téléphone). Aperçu ordinateur et téléphone.
- **E-mails** : chacun choisit ce qu'il reçoit dans Réglages (premier téléchargement, téléchargements regroupés par heure, rappel trois jours avant l'expiration, expiration). Ils ne contiennent jamais le lien.
- **Quota** : les transferts comptent dans l'espace de l'organisation ; quand il faut libérer de la place, ils partent avant les vidéos.
- **Démo** : un transfert d'exemple et une page de téléchargement personnalisée ; aucun envoi possible.
- **Installation** : rien à faire, la base se met à jour toute seule. Prévoyez la place disque des transferts ([guide](DEPLOIEMENT.md#44-transferts-de-fichiers--disque-et-bande-passante)) et complétez vos mentions légales (modèle mis à jour).

## 3.0.2 — 22 décembre 2026

- **Lien Visualisation** : le lecteur, commandes comprises, tient toujours dans la fenêtre, sans défilement.
- **Lecture** : sous Chrome, Firefox et Android, la vidéo n'est plus téléchargée avant le premier appui sur lecture (données mobiles épargnées) ; bibliothèque de lecture allégée (200 Ko de moins).
- **Téléphone** : boutons et marqueurs de la page de revue agrandis au doigt (44 px) ; collection lisible en paysage.
- **Clavier et lecteurs d'écran** : Espace active le bouton du lecteur qui a le focus ; le focus reste en place après Répondre, Modifier, Supprimer, Refuser et quand on réordonne une collection ; marqueurs visibles au focus ; touches Début, Fin et Page sur la barre de temps ; annonces de chargement et d'enregistrement ; liste de choix et compteur de non-lus mieux décrits.
- **Messages** : plus aucune erreur technique ou en anglais dans l'administration ; message clair si aucun projet n'est choisi avant de déposer des fichiers ; les messages du formulaire de révision ne s'effacent plus tout seuls.
- Compression des fichiers texte quand l'hébergeur a `mod_deflate`.
- Site : l'animation de la page d'accueil peut être mise en pause.
- Bibliothèques à jour : mediabunny 1.66 (versions de lecture préparées dans le navigateur), hls.js 1.7.5 (lecture), Svelte 5.63.

## 3.0.1 — 15 novembre 2026

- **Encodage sur le serveur** : la tâche planifiée conseillée passe toutes les minutes (une fois par heure sans encodage sur le serveur) ; l'encodage démarre moins d'une minute après l'envoi. L'image Docker la lance désormais toutes les minutes. Sur un hébergement mutualisé, remplacez `*/5 * * * *` par `* * * * *` dans vos tâches Cron.
- **Démo** : l'adresse de la démo mène directement à l'écran de connexion.
- Site : mentions légales complétées.

## 3.0.0 — 15 novembre 2026

Nouveau départ : belprise devient un logiciel **à code source disponible, que chacun installe sur son serveur** (licence PolyForm Shield 1.0.0). Une installation 2.x ne se met pas à jour en 3.0 : elle se réinstalle.

- **Installation** : assistant en sept étapes dans le navigateur (vérification du serveur, e-mail de test, compte d'exploitation avec double authentification, première organisation, choix de l'encodage) ; image Docker avec FFmpeg, envoi des e-mails par SMTP et tâche planifiée intégrée.
- **Versions de lecture préparées au choix dans le navigateur ou sur le serveur** (FFmpeg, en arrière-plan, une vidéo à la fois, en priorité basse). Sur le serveur, les masters ProRes et MXF s'envoient sans fichier joint : le serveur lit leurs informations, prépare la version de lecture et fait les miniatures.
- **Organisations** : un seul administrateur par organisation, qui peut transférer son rôle ; quota libre fixé par le super-administrateur (en Go, ou sans limite) ; plus de forfaits ni de limite d'utilisateurs.
- **Comptes** : « Mot de passe oublié ? » sur l'écran de connexion ; dix codes de secours pour la double authentification ; double authentification obligatoire au choix de chaque organisation.
- **Mode démo** (`'demo' => true`) : comptes partagés affichés sur l'écran de connexion, aucun envoi de fichier ni d'e-mail, remise à zéro toutes les 6 heures ; c'est la démo publique demo.belprise.fr.
- **Avis de nouvelle version** dans `/superadmin` : le serveur consulte belprise.fr une fois par jour (désactivable).
- **Correctif** : un vrai fichier ProRes `.mov` n'était pas reconnu dans le navigateur.
- Retrait de la bêta (offre de 100 Go et demande d'accès).

## 2.1.1

- Une seule version de lecture, 720p à 3 Mbit/s.
- Import présenté en deux étapes, « Envoi » puis « Optimisation », avec une seule barre de progression.

## 2.1.0

- Versions de lecture encodées dans le navigateur et lues en HLS (Safari et iPhone en natif, hls.js ailleurs) ; « Qualité originale » pour l'administration.
- Masters `.mov` (H.264, HEVC, ProRes) et `.mxf` ; glisser-déposer de plusieurs masters ; import par dossier supprimé.
- Réinitialisation du mot de passe et de la double authentification par e-mail, à l'initiative de l'administrateur ou de l'exploitant.
- Installateur dans le navigateur et mise à jour en une commande, avec retour en arrière automatique.

## 2.0.1

- Masters exportés par Adobe Media Encoder (atomes non standard, timecode XMP).

## 2.0.0

- Plusieurs organisations cloisonnées, avec utilisateurs, rôles et invitations ; super-administrateur.
- Tableau de bord, archivage et bibliothèque du client, collections pour les prospects, identité visuelle de chaque organisation.
- Quotas, déclassement avec purge à 30 jours, suppression différée d'une organisation.
- Lecture continue, statut « Refusé » des révisions, raccourcis clavier, listes filtrables.

## 1.0.0

- Première version : clients, projets, vidéos et versions ; import des masters ; lecteur au timecode exact ; révisions et validation par le client ; liens partagés ; export EDL ; tableau de bord et recherche.
