# mod_jumeau : le jumeau numérique de l'enseignant (Moodle 4.5 à 5.3)

Activité Moodle : les étudiants parlent **à voix haute** avec le jumeau numérique de leur enseignant (sa voix
clonée et, quand il est libre, son visage animé). Le jumeau répond **à partir des documents du cours**, indexés
dans RAGFlow, et affiche ses sources. C'est une IA, et la page le dit.

Le plugin est **universel et autonome** : aucune adresse ni aucun réglage n'est propre à un établissement, et
il ne dépend d'aucun autre plugin. Si le fournisseur d'IA `aiprovider_ragflow` est installé et indexe déjà un
cours sur le même serveur RAGFlow, sa base est réutilisée (réglage « Réutiliser... ») au lieu d'envoyer le cours
une seconde fois.

## Ce qu'il faut

| | Rôle |
|---|---|
| Une **plateforme Jumeaux Numériques** | Fait vivre les jumeaux : reconnaissance de la parole, réponse, voix, visage. Les enseignants y créent leur jumeau. |
| Une **clé d'API** de cette plateforme | Créée par un compte **administrateur** de la plateforme (Lab > Clés API). |
| Un **serveur RAGFlow** et sa clé (facultatif) | Les documents des cours. Il doit être joignable depuis Moodle **et** depuis la plateforme. Sans RAGFlow, le jumeau répond sans les documents du cours. |

## Télécharger

Au choix, les deux s'installent tels quels :

- le bouton vert **Code > Download ZIP** de cette page (fichier `moodle-mod-jumeau-main.zip`) ;
- l'archive [`dist/mod_jumeau.zip`](dist/mod_jumeau.zip) (bouton « Download raw file »), dont l'empreinte
  SHA-256 est dans [`dist/SHA256SUMS.txt`](dist/SHA256SUMS.txt).

## Installation

1. Prendre l'un des deux ZIP ci-dessus, ou reconstruire `dist/mod_jumeau.zip` avec `./build.sh`.
2. Moodle : *Administration du site > Plugins > Installer des plugins*, déposer le ZIP. Moodle reconnaît seul
   le type de plugin (module d'activité) : laisser « Type de plugin » vide.
3. *Administration du site > Plugins > Modules d'activité > Jumeau de l'enseignant* : renseigner l'adresse de
   la plateforme et sa clé, puis l'adresse de RAGFlow et sa clé. Chaque clé est vérifiée avant d'être enregistrée,
   puis conservée chiffrée.
4. Si Moodle refuse une adresse (« sécurité HTTP »), autorisez l'hôte ou le port dans *Sécurité > Sécurité HTTP*.

## Mise à jour d'un Moodle déjà équipé

Une seule commande, par SSH (clé SSH, ou mot de passe dans la variable `SSHPASS`) :

    ./mettre-a-jour.sh root@hote [/var/www/html/moodle] [--force]

Le script construit l'archive et compare la version à celle en place (rien n'est fait si elle est déjà à jour).
Il sauvegarde ensuite l'ancien dossier dans `/root/mod_jumeau-<version>-sauvegarde-<date>.tgz`, remplace les
fichiers, lance la mise à niveau de Moodle, vide les caches et contrôle la version enregistrée en base.

## Utilisation

**L'enseignant.**
- Il ajoute l'activité « Jumeau de l'enseignant ».
- Le bouton « Créer ou gérer mon jumeau » l'emmène sur la plateforme, déjà connecté avec son identité Moodle,
  sans second mot de passe. Il y enregistre sa voix et dépose une photo ou une courte vidéo, avec son accord.
- Il choisit ensuite son jumeau dans l'activité et règle :
  - les réponses à partir des documents du cours ;
  - la transcription : désactivée par défaut, l'étudiant est prévenu quand elle est activée ;
  - la durée de conservation ;
  - l'achèvement, en minutes de conversation.

**L'étudiant.** Il ouvre l'activité puis la conversation. Celle-ci s'affiche dans la page par un lien à usage
unique. Si le visage animé est occupé par une autre conversation, il continue en **voix seule**.

**Le rapport.**
- Il donne toujours les statistiques et, de façon anonyme, les **questions auxquelles le cours ne répondait pas**.
- L'enseignant peut **répondre à ces questions** depuis le rapport. La réponse s'affiche dans la conversation de
  chaque étudiant qui a posé la question : tout de suite s'il est en train de parler au jumeau, sinon dès qu'il
  rouvre l'activité, avant même de démarrer. L'étudiant reçoit aussi une notification Moodle. L'enseignant ne sait
  pas qui a posé la question ; il voit seulement combien d'étudiants ont lu sa réponse. Le jumeau connaît ensuite
  cette réponse et peut en reparler avec l'étudiant.
- Il peut aussi répondre à **n'importe quelle question** depuis les transcriptions (lien « Répondre à cette
  question » sous chaque échange), avec le même effet.
- Si le Moodle n'a pas de serveur d'envoi d'e-mails, la réponse part quand même (discussion + notification dans
  Moodle) ; les traces techniques de l'envoi d'e-mail vont dans le journal du serveur, jamais sur la page.
- Si l'activité garde les transcriptions, il donne aussi chaque conversation, étudiant par étudiant.

## Contenus des cours pris en compte (multimodal)

| Contenu | Où le plugin le trouve | Ce que le jumeau en retire |
|---|---|---|
| Documents (PDF, Word, PowerPoint, texte, HTML) | Fichier, Dossier, Page, Livre, fichiers insérés dans les Pages et Livres | Le texte, indexé par RAGFlow |
| Vidéos (mp4, mov, webm, mkv...) | Fichier, Dossier, vidéos insérées dans les Pages et Livres, liens directs vers un fichier vidéo | Paroles transcrites et horodatées, diapositives et écrans décrits |
| Audios (mp3, wav, m4a, ogg...) | Mêmes endroits | Paroles transcrites et horodatées |
| Images (png, jpg, gif, webp) | Mêmes endroits (les images insérées de moins de 20 Ko, icônes et puces, sont ignorées) | Texte recopié et schéma décrit |
| Activités H5P | Activité « H5P » de Moodle (paquet .h5p) | Textes, questions et réponses du contenu (sans les libellés d'interface), puis ses médias |
| Sous-titres (.vtt, .srt) | Fichier, Dossier, fichiers insérés | Texte horodaté |
| Vidéos YouTube, Vimeo, Dailymotion | Activité URL, liens et lecteurs insérés dans les Pages et Livres | Titre, auteur et description ; le contenu n'est pas lisible depuis un serveur |

Les vidéos, audios, images et paquets H5P sont convertis en texte par la plateforme Jumeaux (reconnaissance
vocale et modèle de vision), puis ce texte est indexé comme un document sous le nom du média, par exemple
« Cours 3 (vidéo) ». Les médias en lien sont téléchargés par Moodle, avec ses règles de sécurité HTTP.

**Médias d'origine aussi dans RAGFlow** (réglage « Envoyer aussi les médias d'origine à RAGFlow », activé par
défaut). Le fichier d'origine est en plus ajouté à la base du cours, pour que RAGFlow l'indexe avec ses propres
modèles, quand il sait lire le format : images jpg, png, gif, bmp, tif, webp ; audios wav, mp3, aac, flac, ogg ;
vidéos mp4, mov, mkv, avi, mpeg, wmv. Ce suivi est séparé et n'empêche jamais le texte de la plateforme.

Il faut pour cela, dans RAGFlow (*Paramètres du modèle* ou *Fournisseurs de modèles*) :

| Type de modèle RAGFlow | Sert à | Sans lui |
|---|---|---|
| Vision (`image2text`, « Img2txt ») | Décrire les images dont l'OCR trouve peu de texte, et résumer les vidéos (3 images de la vidéo) | Images : seul le texte lu par l'OCR est indexé ; vidéos : échec |
| Transcription audio (`speech2text`, « Sequence2txt ») | Transcrire les audios | Audios : échec |

Après avoir réglé ces modèles, le bouton de relance des documents en échec relance aussi les médias d'origine.

## Assistant Moodle (agents et serveur MCP), facultatif, depuis la 0.5.0

> **Fonction facultative.** Le plugin s'installe et fonctionne sur n'importe quel Moodle 4.5 à 5.3 sans elle : si
> aucun serveur MCP n'est renseigné, rien n'est créé (ni service web, ni jeton), la case n'apparaît pas dans les
> activités et aucun bouton n'est affiché. Le jumeau, les documents du cours et les rapports ne dépendent pas d'elle.

Une activité peut proposer, en plus du jumeau, une **conversation écrite avec un assistant Moodle**. Selon le rôle
de la personne, l'assistant est l'agent **étudiant**, **enseignant** ou **administratif** de RAGFlow. Il utilise les
outils d'un serveur MCP Moodle pour consulter Moodle et préparer des modifications.

- **Les droits sont ceux de la personne.** À la première question, le plugin crée le service web « Agents Jumeaux » et
  un jeton Moodle au nom de la personne, valable **une heure**. Moodle décide donc lui-même de ce qu'elle peut voir ou
  changer.
- **L'identité ne passe pas par l'IA.** Le plugin ouvre une session sur le serveur MCP et transmet sa référence dans un
  en-tête HTTP que RAGFlow relaie au serveur MCP. Le modèle d'IA ne la voit jamais.
- **Aucune modification sans accord.** Une modification (note, inscription, quiz…) est seulement préparée ; elle
  s'affiche avec « Confirmer » et « Annuler », et n'est faite qu'au clic sur « Confirmer » (10 minutes au plus).
  Depuis la 0.5.3, le résumé à confirmer donne le nom des éléments visés (cours, groupe, personne, activité, quiz,
  forum, devoir), lu dans Moodle avec les droits de la personne, et signale un numéro qui ne correspond à rien.
- **Réglages du site** (section « Assistant Moodle ») : adresse du serveur MCP, clé du plugin (`MCP_PLUGIN_KEY`),
  adresse IP du serveur MCP pour restreindre les jetons, et identifiant de l'agent RAGFlow de chaque rôle. L'adresse
  et la clé de RAGFlow sont celles de la section « Documents du cours ».
- **Dans l'activité** : case « Proposer l'assistant Moodle », **désactivée par défaut**. Le bouton « Ouvrir
  l'assistant Moodle » apparaît alors sur la page de l'activité.
- **Prérequis côté Moodle** (vérifiés dans la page de réglages, qui dit ce qui manque) : services web activés, protocole
  REST activé, droit « webservice/rest:use » pour les utilisateurs. Sans eux, le bouton reste caché.
- Les sessions expirées et leurs jetons sont supprimés par une tâche planifiée toutes les 10 minutes.
- **Mémoire de la conversation** (depuis la 0.5.2) : le plugin garde lui-même les 6 derniers échanges de la session,
  chiffrés, et les transmet à l'agent dans la variable `historique` (effacés avec la session). Dans l'agent RAGFlow,
  mettez la taille de l'historique des messages à 0 et placez `{begin@historique}` dans le prompt système : l'historique
  propre à RAGFlow contient ses notes « Running the … tool… », que le modèle finit par imiter au lieu d'appeler les outils.
- **Suite d'actions** (depuis la 0.5.4) : après une confirmation, la réponse de Moodle (numéro du quiz, de la catégorie,
  de la question créés…) est notée dans cet historique ; l'agent s'en sert pour l'étape suivante au lieu de supposer un
  numéro.
- **Relance automatique** (depuis la 0.5.4) : si l'agent échoue en route (erreur de RAGFlow), le plugin annule ce qu'il
  avait préparé pendant cet essai et repose la question une fois, dans une nouvelle conversation RAGFlow. Aucun message
  d'erreur technique n'est affiché.
- **Promesse sans action** (depuis la 0.5.5-0.5.6) : après chaque réponse, le plugin note dans l'historique ce qui a
  vraiment été préparé. Si une réponse annonce le bouton « Confirmer » alors qu'aucun outil n'a rien préparé, la
  question est reposée une fois avec un rappel ; si rien n'est toujours préparé, la personne lit « Je n'ai pas pu préparer
  cette modification » au lieu d'une promesse vide.
- **Enchaînement automatique** (depuis la 0.5.7) : après un clic sur « Confirmer », s'il ne reste aucune autre
  modification en attente, l'assistant poursuit seul la demande de la personne (étape suivante avec un nouveau bouton,
  ou « tout est fait »). Exemple : « ajoute au quiz une question vrai/faux » = catégorie, question puis ajout au quiz,
  trois confirmations sans rien retaper.

### Le jumeau utilise l'assistant (depuis la 0.6.0)

- **Dans l'activité** : case « Le jumeau peut utiliser l'assistant Moodle », **désactivée par défaut**, utilisable
  seulement si « Proposer l'assistant Moodle » est cochée.
- **Ce que fait le jumeau** : quand on lui parle de Moodle (notes, dates, devoirs, participants, création ou
  modification), il dit une courte phrase d'attente, transmet la demande à l'assistant de la personne, puis répond à
  l'oral. C'est le même assistant que la conversation écrite (mêmes droits, même historique, même relance).
- **Aucune modification par la voix** : ce qui est préparé s'affiche **sous le jumeau**, dans la page Moodle, avec
  « Confirmer » et « Annuler ». Le jumeau ne peut ni confirmer ni annuler. Après « Confirmer », la suite de la demande
  s'affiche au même endroit.
- **Accès du jumeau** : à l'ouverture de la conversation, le plugin donne à la plateforme Jumeaux une adresse
  (`/mod/jumeau/agents_voice.php`) et une clé aléatoire propre à la personne et à l'activité, valable **une heure**,
  remplacée à chaque nouvelle conversation. Moodle n'en garde que l'empreinte ; la plateforme la garde chiffrée et
  l'efface à la fin de la conversation. À chaque demande, Moodle vérifie de nouveau que la personne voit l'activité et
  peut parler au jumeau.
- **Prérequis** : la plateforme Jumeaux doit pouvoir joindre l'adresse du Moodle (HTTPS) ; une plateforme plus
  ancienne ignore simplement l'option.

## Données et sécurité

| Donnée | Ce que fait le plugin |
|---|---|
| Clé de la plateforme | Elle ne quitte jamais le serveur Moodle. La photo du jumeau est relayée par `media.php`. |
| Identité de l'étudiant | La plateforme ne reçoit qu'une référence opaque (empreinte du site et de l'identifiant) et le prénom, jamais l'adresse électronique. |
| Clé RAGFlow | Elle est transmise pour chaque conversation, chiffrée sur la plateforme et effacée à la fin de la conversation. |
| Questions et réponses | Elles sont effacées sur la plateforme après la durée de conservation. Moodle ne garde que les chiffres (durée, nombre de questions) utiles à l'achèvement. |
| Données personnelles (RGPD) | Export et effacement sont pris en charge. L'effacement est aussi demandé à la plateforme. |

## Développement

Les tests PHPUnit (29) passent sur Moodle 4.5.7 et 5.1.8 (installé et vérifié sur 5.3), et le code respecte la norme de codage de Moodle (phpcs).

    php vendor/bin/phpunit --testsuite mod_jumeau_testsuite

## Licence

GNU GPL v3 ou ultérieure, comme Moodle (voir [LICENSE](LICENSE)).
