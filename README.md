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

L'archive prête à installer est dans ce dépôt : [`dist/mod_jumeau.zip`](dist/mod_jumeau.zip) (bouton
« Download raw file »). Son empreinte SHA-256 est dans [`dist/SHA256SUMS.txt`](dist/SHA256SUMS.txt).

## Installation

1. Prendre `dist/mod_jumeau.zip`, ou le reconstruire avec `./build.sh`.
2. Moodle : *Administration du site > Plugins > Installer des plugins*, déposer le ZIP.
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
- Si l'activité garde les transcriptions, il donne aussi chaque conversation, étudiant par étudiant.

## Données et sécurité

| Donnée | Ce que fait le plugin |
|---|---|
| Clé de la plateforme | Elle ne quitte jamais le serveur Moodle. La photo du jumeau est relayée par `media.php`. |
| Identité de l'étudiant | La plateforme ne reçoit qu'une référence opaque (empreinte du site et de l'identifiant) et le prénom, jamais l'adresse électronique. |
| Clé RAGFlow | Elle est transmise pour chaque conversation, chiffrée sur la plateforme et effacée à la fin de la conversation. |
| Questions et réponses | Elles sont effacées sur la plateforme après la durée de conservation. Moodle ne garde que les chiffres (durée, nombre de questions) utiles à l'achèvement. |
| Données personnelles (RGPD) | Export et effacement sont pris en charge. L'effacement est aussi demandé à la plateforme. |

## Développement

Les tests PHPUnit (24) passent sur Moodle 4.5.7 et 5.1.8 (installé et vérifié sur 5.3), et le code respecte la norme de codage de Moodle (phpcs).

    php vendor/bin/phpunit --testsuite mod_jumeau_testsuite

## Licence

GNU GPL v3 ou ultérieure, comme Moodle (voir [LICENSE](LICENSE)).
