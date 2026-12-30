<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Strings for mod_jumeau (French).
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['agent_admin'] = 'Agent RAGFlow : administratif';
$string['agent_desc'] = 'Identifiant de l\'agent dans RAGFlow (page de l\'agent, dans son adresse). Laissez vide si ce rôle n\'a pas d\'agent.';
$string['agent_enseignant'] = 'Agent RAGFlow : enseignant';
$string['agent_etudiant'] = 'Agent RAGFlow : étudiant';
$string['agents_actiongone'] = 'Cette modification n\'est plus disponible : elle a déjà été traitée ou elle a expiré (10 minutes). Redemandez-la à l\'assistant si besoin.';
$string['agents_ai'] = 'L\'assistant est une intelligence artificielle. Il peut se tromper : vérifiez les informations importantes. Il agit avec vos droits Moodle, et aucune modification n\'est faite sans votre confirmation.';
$string['agents_assistant'] = 'Assistant';
$string['agents_badquestion'] = 'Écrivez une question de 4 000 caractères au plus.';
$string['agents_cancel'] = 'Annuler';
$string['agents_cancelled'] = 'Modification annulée : rien n\'a été changé.';
$string['agents_confirm'] = 'Confirmer';
$string['agents_done'] = 'C\'est fait : la modification a été enregistrée dans Moodle.';
$string['agents_end'] = 'Terminer la session';
$string['agents_ended'] = 'Session terminée. Une nouvelle session s\'ouvrira à votre prochaine question.';
$string['agents_error'] = 'La demande n\'a pas abouti. Réessayez dans un instant.';
$string['agents_failed'] = 'L\'assistant n\'a pas pu répondre pour le moment. Réessayez dans un instant.';
$string['agents_intro_admin'] = 'Posez vos questions sur la plateforme ou demandez une action d\'administration : cours, catégories, comptes, inscriptions, groupes, notes, compétences.';
$string['agents_intro_enseignant'] = 'Posez vos questions sur vos cours ou demandez une action : quiz et questions, devoirs et notes, groupes, inscriptions, forums, calendrier.';
$string['agents_intro_etudiant'] = 'Posez vos questions sur vos cours : contenu, devoirs, notes, quiz, calendrier, forums. L\'assistant ne voit que ce que Moodle vous permet de voir.';
$string['agents_missing_rest'] = 'Le protocole REST n\'est pas activé (Administration du site > Serveur > Services web > Gérer les protocoles).';
$string['agents_missing_settings'] = 'Les réglages ci-dessous sont incomplets : adresse et clé du serveur MCP, adresse et clé de RAGFlow (section « Documents du cours »), et au moins un agent.';
$string['agents_missing_webservices'] = 'Les services web ne sont pas activés sur ce site (Administration du site > Fonctions avancées).';
$string['agents_moodlerefused'] = 'Moodle a refusé la modification : {$a}';
$string['agents_noanswer'] = 'L\'assistant n\'a pas donné de réponse. Reformulez votre question.';
$string['agents_norole'] = 'Aucun assistant n\'est prévu pour votre rôle sur ce site.';
$string['agents_notadmin'] = 'L\'assistant administratif est réservé aux administrateurs du site.';
$string['agents_notconfigured'] = 'L\'assistant Moodle n\'est pas encore configuré sur ce site (serveur MCP et agents RAGFlow, dans les réglages du plugin).';
$string['agents_notprepared'] = 'Je n\'ai pas pu préparer cette modification. Reformulez votre demande ou réessayez dans un instant.';
$string['agents_off'] = 'L\'assistant Moodle n\'est pas activé dans cette activité.';
$string['agents_open'] = 'Ouvrir l\'assistant Moodle';
$string['agents_open_desc'] = 'Conversation écrite avec un assistant qui consulte Moodle pour vous et prépare les modifications que vous confirmez.';
$string['agents_pending'] = 'Modification à confirmer';
$string['agents_pending_destructive'] = 'Suppression à confirmer';
$string['agents_placeholder'] = 'Votre question, par exemple : quels devoirs dois-je rendre cette semaine ?';
$string['agents_question'] = 'Votre question';
$string['agents_send'] = 'Envoyer';
$string['agents_status_missing'] = 'L\'assistant Moodle n\'est pas encore utilisable :';
$string['agents_status_ready'] = 'L\'assistant Moodle est prêt. Il s\'active ensuite activité par activité.';
$string['agents_thinking'] = 'L\'assistant cherche…';
$string['agents_title'] = 'Assistant Moodle';
$string['agents_unavailable'] = 'Le service de l\'assistant est momentanément indisponible. Réessayez dans un instant.';
$string['agents_you'] = 'Vous';
$string['agentsoption'] = 'Proposer l\'assistant Moodle';
$string['agentsoption_help'] = 'Ajoute à l\'activité une conversation écrite avec un assistant qui consulte Moodle et prépare des modifications avec les droits de la personne : agent étudiant, enseignant ou administratif selon le rôle. Aucune modification n\'est faite sans un clic sur « Confirmer ». Désactivé par défaut.';
$string['back'] = 'Retour à l\'activité';
$string['cachedef_portraits'] = 'Photos des jumeaux';
$string['completiondetail:minutes'] = 'Converser avec le jumeau pendant {$a} minutes';
$string['completionminutes'] = 'Minutes de conversation exigées :';
$string['completionminutesgroup'] = 'Durée de conversation';
$string['contact'] = 'Coordonnées de l\'enseignant';
$string['contact_help'] = 'Données par le jumeau seulement si un étudiant lui demande comment joindre l\'enseignant (adresse e-mail, téléphone…), jamais de lui-même. Préremplies avec votre adresse à la création de l\'activité ; laissez vide pour que le jumeau réponde qu\'il ne peut pas les communiquer.';
$string['conversation'] = 'Conversation avec le jumeau de l\'enseignant';
$string['conversations'] = 'Conversations des étudiants';
$string['dataset_description'] = 'Documents du cours Moodle {$a} (envoyés par l\'activité Jumeau numérique de l\'enseignant).';
$string['diag_component'] = 'Le composant « {$a} » de RAGFlow est en défaut';
$string['diag_nodefaultembedding'] = 'Aucun modèle d\'embedding par défaut défini dans RAGFlow.';
$string['diag_noembedding'] = 'Aucun modèle d\'embedding disponible dans RAGFlow : l\'indexation des documents est impossible.';
$string['error_badkey'] = 'La clé API a été refusée par RAGFlow.';
$string['error_badurl'] = 'Adresse invalide (attendu : http(s)://hôte[:port]).';
$string['error_badurl_platform'] = 'Adresse de plateforme invalide (attendu : https://hôte).';
$string['error_blocked'] = 'La sécurité HTTP de Moodle bloque cette adresse ({$a}). Dans Administration du site > Général > Sécurité > Sécurité HTTP, retirez l\'hôte des hôtes bloqués ou ajoutez le port aux ports autorisés, puis réessayez.';
$string['error_download'] = 'Le téléchargement de {$a->url} a échoué : {$a->detail}';
$string['error_encrypt'] = 'La clé n\'a pas pu être chiffrée et n\'a donc pas été enregistrée : {$a}';
$string['error_engine'] = 'Erreur de RAGFlow (HTTP {$a}).';
$string['error_indexfailed'] = 'Échec de l\'indexation.';
$string['error_media'] = 'La conversion de ce média en texte a échoué : {$a}';
$string['error_minutes'] = 'Indiquez un nombre de minutes supérieur à zéro.';
$string['error_noplatform'] = 'La plateforme Jumeaux n\'est pas encore configurée (Administration du site > Plugins > Modules d\'activité > Jumeau de l\'enseignant).';
$string['error_notconfigured'] = 'Aucun serveur RAGFlow n\'est configuré : le jumeau répond sans les documents du cours.';
$string['error_notext'] = 'Aucun texte exploitable, même avec l\'OCR.';
$string['error_notplatform'] = 'Réponse inattendue (HTTP {$a}) : est-ce bien une plateforme Jumeaux ?';
$string['error_notragflow'] = 'Réponse inattendue (HTTP {$a}) : est-ce bien RAGFlow ?';
$string['error_password'] = 'Fichier protégé par mot de passe : à remplacer dans le cours par une version non protégée. Détail : {$a}';
$string['error_platform'] = 'Erreur de la plateforme Jumeaux (HTTP {$a}).';
$string['error_platformkey'] = 'La clé d\'API a été refusée par la plateforme Jumeaux (révoquée ou mal saisie).';
$string['error_platformunreachable'] = 'La plateforme Jumeaux est injoignable : {$a}';
$string['error_rawmedia'] = 'RAGFlow n\'a pas pu indexer le fichier d\'origine (vérifiez qu\'un modèle de vision et un modèle de transcription audio par défaut sont réglés dans RAGFlow, Fournisseurs de modèles) : {$a}';
$string['error_retention'] = 'La durée de conservation ne peut pas être négative.';
$string['error_start'] = 'La conversation n\'a pas pu démarrer. Réessayez dans un instant ; si cela continue, prévenez votre enseignant.';
$string['error_toolarge'] = 'fichier plus lourd que la taille maximale d\'un média';
$string['error_transient'] = 'Moteur d\'indexation surchargé (relancé {$a->n} fois sans succès). Détail : {$a->detail}';
$string['error_unreachable'] = 'RAGFlow est injoignable : {$a}';
$string['error_verify'] = 'Clé non enregistrée : {$a}';
$string['event_conversation_started'] = 'Conversation démarrée';
$string['extensions'] = 'Types de fichiers indexés';
$string['extensions_desc'] = 'Extensions envoyées à RAGFlow, séparées par des virgules. Les chapitres de livre et les pages sont toujours envoyés.';
$string['includehidden'] = 'Inclure les contenus cachés';
$string['includehidden_desc'] = 'Indexer aussi les activités et sections cachées aux étudiants (brouillons, corrigés). Déconseillé : le jumeau pourrait les citer.';
$string['includerestricted'] = 'Inclure les contenus à accès restreint';
$string['includerestricted_desc'] = 'Indexer aussi les contenus soumis à des restrictions d\'accès (groupe, date, note). Le jumeau ne peut pas appliquer ces restrictions.';
$string['indexlinks'] = 'Indexer les vidéos et médias en lien';
$string['indexlinks_desc'] = 'Activités URL, liens et lecteurs insérés dans les Pages et les Livres : un lien vers un fichier vidéo, audio ou image est téléchargé par Moodle (avec ses règles de sécurité HTTP) puis traité comme un média du cours ; une vidéo YouTube, Vimeo ou Dailymotion est indexée par son titre, son auteur et sa description, ces sites ne donnant pas le contenu de leurs vidéos aux serveurs (pour le rendre lisible, déposez dans le cours le fichier de la vidéo ou ses sous-titres, .vtt ou .srt).';
$string['jumeau:addinstance'] = 'Ajouter une activité Jumeau de l\'enseignant';
$string['jumeau:managetwin'] = 'Créer ou gérer son jumeau sur la plateforme';
$string['jumeau:talk'] = 'Converser avec le jumeau';
$string['jumeau:view'] = 'Voir l\'activité Jumeau';
$string['jumeau:viewreports'] = 'Voir le rapport des conversations';
$string['jumeauxerror'] = '{$a}';
$string['jumeauxkey'] = 'Clé d\'API de la plateforme';
$string['jumeauxkey_desc'] = 'Créée sur la plateforme par un compte administrateur (Lab > Clés API) : une telle clé peut proposer le jumeau de chaque enseignant et leur donner un lien de connexion. Conservée chiffrée ; laissez vide pour garder la clé actuelle.';
$string['jumeauxurl'] = 'Adresse de la plateforme Jumeaux';
$string['jumeauxurl_desc'] = 'Par exemple https://jumeaux.exemple.edu.';
$string['keyhint'] = 'La clé actuelle se termine par …{$a}.';
$string['linktext_author'] = 'Auteur : {$a->author} ({$a->site})';
$string['linktext_description'] = 'Description : {$a}';
$string['linktext_note'] = 'Seuls le titre, l\'auteur et la description de cette vidéo en ligne sont connus ; son contenu (paroles, images) n\'a pas été transcrit.';
$string['linktext_title'] = 'Vidéo en ligne donnée dans le cours : « {$a->title} »';
$string['linktext_where'] = 'Adresse : {$a->url} (dans « {$a->activity} », {$a->section})';
$string['managetwin'] = 'Créer ou gérer mon jumeau';
$string['managetwin_help'] = 'Ouvre la plateforme Jumeaux, déjà connecté avec votre identité Moodle : enregistrez votre voix et déposez une photo ou une courte vidéo (avec votre accord). Revenez ensuite ici et rechargez la page pour choisir votre jumeau.';
$string['maxfilemb'] = 'Taille maximale d\'un fichier (Mo)';
$string['maxfilemb_desc'] = 'Les fichiers plus lourds ne sont pas envoyés.';
$string['maxmediamb'] = 'Taille maximale d\'une vidéo, d\'un audio ou d\'une image (Mo)';
$string['maxmediamb_desc'] = 'Les médias plus lourds ne sont pas envoyés. La plateforme accepte 600 Mo par média au plus.';
$string['maxuploads'] = 'Fichiers envoyés par cours et par passage';
$string['maxuploads_desc'] = 'La tâche planifiée envoie au plus ce nombre de fichiers par cours toutes les 10 minutes, pour qu\'un gros cours ne bloque pas le cron.';
$string['mcpiprestriction'] = 'Adresse du serveur MCP pour les jetons';
$string['mcpiprestriction_desc'] = 'Adresse IP (ou plage) depuis laquelle le serveur MCP appelle Moodle. Les jetons d\'une heure créés pour les agents ne marchent que depuis cette adresse. Laissez vide pour ne pas restreindre.';
$string['mcpkey'] = 'Clé du plugin pour le serveur MCP';
$string['mcpkey_desc'] = 'Clé MCP_PLUGIN_KEY du serveur MCP Moodle. Elle est chiffrée et ne s\'affiche plus ensuite ; laissez le champ vide pour garder la clé actuelle.';
$string['mcpurl'] = 'Adresse du serveur MCP Moodle';
$string['mcpurl_desc'] = 'Par exemple https://moodle-mcp.example.edu (sans /etudiant/mcp).';
$string['mediaextensions'] = 'Médias convertis en texte';
$string['mediaextensions_desc'] = 'Vidéos, enregistrements audio, images et activités H5P des cours, séparés par des virgules. La plateforme Jumeaux transcrit la parole (horodatée), décrit les diapositives montrées dans les vidéos et les images, lit les textes, questions et médias des activités H5P, puis le texte est indexé comme un document. Laisser vide pour ignorer les médias.';
$string['mediakind_audio'] = 'audio';
$string['mediakind_h5p'] = 'activité interactive';
$string['mediakind_image'] = 'image';
$string['mediakind_onlinevideo'] = 'vidéo en ligne';
$string['mediakind_subtitles'] = 'sous-titres';
$string['mediakind_video'] = 'vidéo';
$string['messageprovider:teacherreply'] = 'Réponse de votre enseignant à une question posée à son jumeau';
$string['minimagekb'] = 'Plus petite image insérée dans une page (Ko)';
$string['minimagekb_desc'] = 'Les images insérées dans le texte des Pages et des Livres plus légères que cela sont ignorées (icônes, puces, décorations). Les images des activités Fichier et Dossier sont toujours envoyées.';
$string['modulename'] = 'Jumeau de l\'enseignant';
$string['modulename_help'] = 'Les étudiants parlent à voix haute avec le jumeau numérique de leur enseignant (sa voix et, quand il est disponible, son visage animé), une IA qui répond à partir des documents du cours et affiche ses sources. L\'enseignant voit des statistiques et les questions auxquelles le cours ne répondait pas ; les transcriptions seulement s\'il les active.';
$string['modulenameplural'] = 'Jumeaux de l\'enseignant';
$string['noinstances'] = 'Aucune activité Jumeau dans ce cours.';
$string['notify_answer'] = 'Réponse de {$a}';
$string['notify_footer'] = 'La réponse s\'affiche aussi dans votre discussion avec le jumeau.';
$string['notify_intro'] = '{$a->teacher} a répondu à la question que vous aviez posée à son jumeau (activité « {$a->activity} »).';
$string['notify_question'] = 'Votre question';
$string['notify_small'] = '{$a->teacher} a répondu à votre question « {$a->question} »';
$string['notify_subject'] = 'Votre enseignant a répondu à votre question';
$string['pluginadministration'] = 'Administration du jumeau de l\'enseignant';
$string['pluginname'] = 'Jumeau de l\'enseignant';
$string['privacy:metadata:agents'] = 'L\'assistant Moodle envoie la question à l\'agent RAGFlow de votre rôle et ouvre une session d\'une heure sur le serveur MCP Moodle, qui consulte Moodle avec vos droits.';
$string['privacy:metadata:agents:firstname'] = 'Votre prénom, pour que l\'assistant s\'adresse à vous.';
$string['privacy:metadata:agents:question'] = 'La question écrite.';
$string['privacy:metadata:agents:token'] = 'Un jeton Moodle à votre nom, valable une heure, gardé chiffré par le serveur MCP pendant la session.';
$string['privacy:metadata:jumeau_agent'] = 'Session ouverte avec l\'assistant Moodle (une heure au plus).';
$string['privacy:metadata:jumeau_agent:expires'] = 'Fin de la session.';
$string['privacy:metadata:jumeau_agent:history'] = 'Les derniers échanges de la conversation, chiffrés, effacés avec la session.';
$string['privacy:metadata:jumeau_agent:role'] = 'Rôle de l\'assistant (étudiant, enseignant ou administratif).';
$string['privacy:metadata:jumeau_agent:userid'] = 'La personne qui utilise l\'assistant.';
$string['privacy:metadata:jumeau_conv'] = 'Conversations démarrées par un étudiant, avec leurs chiffres.';
$string['privacy:metadata:jumeau_conv:duration'] = 'Durée de la conversation.';
$string['privacy:metadata:jumeau_conv:sessionid'] = 'Identifiant de la conversation sur la plateforme Jumeaux.';
$string['privacy:metadata:jumeau_conv:timecreated'] = 'Début de la conversation.';
$string['privacy:metadata:jumeau_conv:turns'] = 'Nombre de questions posées.';
$string['privacy:metadata:jumeau_conv:userid'] = 'L\'étudiant.';
$string['privacy:metadata:jumeaux'] = 'La plateforme Jumeaux conduit la conversation (reconnaissance de la parole, réponse, voix et visage du jumeau).';
$string['privacy:metadata:jumeaux:contact'] = 'Les coordonnées de l\'enseignant saisies dans l\'activité, données par le jumeau seulement à un étudiant qui les demande.';
$string['privacy:metadata:jumeaux:exchanges'] = 'Les questions (pour les statistiques) et, seulement si l\'activité garde les transcriptions, les réponses.';
$string['privacy:metadata:jumeaux:learner_name'] = 'Le prénom, pour que le jumeau s\'adresse à l\'étudiant.';
$string['privacy:metadata:jumeaux:learner_ref'] = 'Référence opaque de l\'étudiant (pas son adresse électronique).';
$string['privacy:metadata:jumeaux:replier_name'] = 'Nom de l\'enseignant qui répond à une question, affiché à l\'étudiant qui l\'a posée.';
$string['privacy:metadata:jumeaux:speech'] = 'La voix de l\'étudiant (et sa caméra s\'il l\'allume) pendant la conversation, analysées et jamais enregistrées.';
$string['ragflowerror'] = '{$a}';
$string['ragflowkey'] = 'Clé d\'API RAGFlow';
$string['ragflowkey_desc'] = 'Conservée chiffrée ; transmise aussi à la plateforme pour chaque conversation (chiffrée et effacée à la fin) afin que le jumeau cherche dans le cours. Laissez vide pour garder la clé actuelle.';
$string['ragflowurl'] = 'Adresse de RAGFlow';
$string['ragflowurl_desc'] = 'Doit être joignable depuis ce serveur Moodle ET depuis la plateforme Jumeaux. Par exemple https://rag.exemple.edu.';
$string['rawmedia'] = 'Envoyer aussi les médias d\'origine à RAGFlow';
$string['rawmedia_desc'] = 'En plus du texte produit par la plateforme Jumeaux, le fichier d\'origine (image, audio, vidéo) est ajouté à la base du cours pour que RAGFlow l\'indexe avec ses propres modèles : images (OCR, puis modèle de vision par défaut), audios (modèle de transcription par défaut), vidéos (modèle de vision par défaut). Les formats que RAGFlow ne lit pas (webm, m4a, opus...) ne sont envoyés que sous forme de texte. Sans ces modèles dans RAGFlow, la copie échoue sans toucher au texte.';
$string['reply_asked'] = 'posée {$a} fois';
$string['reply_empty'] = 'Écrivez une réponse avant de l\'envoyer.';
$string['reply_label'] = 'Votre réponse';
$string['reply_placeholder'] = 'Votre réponse à cette question';
$string['reply_send'] = 'Envoyer la réponse';
$string['reply_sent'] = 'Réponse envoyée : elle s\'affiche dans la discussion de l\'étudiant ({$a} étudiant(s) prévenu(s)).';
$string['reply_status'] = 'Envoyée le {$a->at} · lue par {$a->seen} sur {$a->total}';
$string['reply_toggle'] = 'Répondre à cette question';
$string['reply_update'] = 'Modifier la réponse';
$string['reply_yours'] = 'Votre réponse :';
$string['report'] = 'Rapport des conversations';
$string['report_duration'] = '{$a} min';
$string['report_locked'] = 'Une synchronisation est déjà en cours pour ce cours.';
$string['report_nocourse'] = 'Cours inconnu.';
$string['report_none'] = 'Rien pour l\'instant.';
$string['report_notcovered'] = 'hors cours';
$string['report_notranscript'] = 'Les transcriptions ne sont pas gardées pour cette activité (réglages de l\'activité, « Garder les transcriptions »).';
$string['report_sources'] = 'Sources : {$a}';
$string['report_transcripts'] = 'Transcriptions';
$string['report_unanswered'] = 'Questions auxquelles le cours ne répondait pas';
$string['report_unanswered_help'] = 'Anonymes. Ce que les étudiants ont cherché en vain dans les documents du cours : des pistes pour compléter le cours. Vous pouvez y répondre : votre réponse s\'affiche dans la discussion de chaque étudiant qui a posé la question (pendant sa conversation, ou à la suivante) et il reçoit une notification, sans que vous sachiez qui l\'a posée.';
$string['retentiondays'] = 'Conserver les conversations (jours)';
$string['retentiondays_help'] = 'Après ce délai, les questions et réponses sont effacées sur la plateforme ; Moodle ne garde que les chiffres (durée, nombre de questions) utiles à l\'achèvement. 0 les garde jusqu\'à la suppression de l\'activité.';
$string['reuseprovider'] = 'Réutiliser les documents de cours déjà indexés par le fournisseur d\'IA RAGFlow';
$string['reuseprovider_desc'] = 'Si le plugin aiprovider_ragflow est installé, utilise le même serveur RAGFlow et indexe déjà un cours, sa base est utilisée au lieu d\'envoyer le cours une seconde fois. Sinon, ce plugin fonctionne seul.';
$string['settings_agents'] = 'Assistant Moodle (facultatif)';
$string['settings_agents_desc'] = 'Fonction facultative : laissez cette section vide si vous n\'avez pas de serveur MCP Moodle, le jumeau fonctionne sans elle. Si elle est remplie, des agents RAGFlow (étudiant, enseignant, administratif) utilisent les outils du serveur MCP Moodle avec les droits de la personne qui pose la question. Le plugin crée alors, à la première utilisation, le service web « Agents Jumeaux » et un jeton d\'une heure par personne. L\'assistant s\'active ensuite activité par activité. Il faut que les services web et le protocole REST soient activés, et que les utilisateurs aient le droit « webservice/rest:use ».';
$string['settings_platform'] = 'Plateforme Jumeaux';
$string['settings_platform_desc'] = 'La plateforme qui fait vivre les jumeaux (voix, visage, conversation). Autorisez son adresse dans la sécurité HTTP de Moodle si besoin.';
$string['settings_rag'] = 'Documents des cours (RAGFlow)';
$string['settings_rag_desc'] = 'Les cours qui contiennent une activité Jumeau sont indexés dans RAGFlow (une base par cours) ; le jumeau répond à partir de ces documents et affiche ses sources. Sans RAGFlow, le jumeau répond sans les documents du cours.';
$string['start'] = 'Ouvrir la conversation';
$string['stat_conversations'] = 'conversations';
$string['stat_minutes'] = 'minutes de conversation';
$string['stat_questions'] = 'questions';
$string['stat_students'] = 'étudiants';
$string['stat_unanswered'] = 'questions hors du cours';
$string['stat_voiceonly'] = 'en voix seule (visage occupé)';
$string['state_documents'] = 'Documents du cours pour le jumeau : {$a->ready} prêts, {$a->indexing} en cours d\'indexation, {$a->failed} en échec.';
$string['state_nocourse'] = 'Cette activité n\'utilise pas les documents du cours.';
$string['state_provider'] = '(indexés par le fournisseur d\'IA RAGFlow)';
$string['task_cleanup_agents'] = 'Fin des sessions expirées de l\'assistant Moodle';
$string['task_pull_sessions'] = 'Conversations des jumeaux : chiffres et conservation';
$string['task_refresh_status'] = 'Jumeau : état d\'indexation des documents de cours';
$string['task_sync_courses'] = 'Jumeau : envoi des documents de cours à RAGFlow';
$string['teacherpanel'] = 'Pour l\'enseignant';
$string['transcript'] = 'Garder les transcriptions';
$string['transcript_help'] = 'Désactivé : vous voyez des statistiques et, de façon anonyme, les questions auxquelles le cours ne répondait pas. Activé : vous voyez aussi chaque conversation, étudiant par étudiant ; les étudiants en sont prévenus avant de démarrer.';
$string['twin'] = 'Jumeau';
$string['twin_help'] = 'Les jumeaux numériques des enseignants de ce cours (le vôtre compris), créés sur la plateforme Jumeaux.';
$string['twin_voiceonly'] = '- voix seule, pas encore de visage';
$string['usecourse'] = 'Répondre à partir des documents du cours';
$string['usecourse_help'] = 'Le jumeau cherche dans les fichiers, livres et pages du cours (indexés dans RAGFlow), répond à partir d\'eux et affiche ses sources ; quand le cours ne traite pas une question, il le dit.';
$string['view_ai'] = 'Ce jumeau est une intelligence artificielle, avec la voix et le visage de votre enseignant. Il répond à partir des documents du cours et peut se tromper : vérifiez les points importants auprès de votre enseignant.';
$string['view_devices'] = 'Autorisez le micro quand votre navigateur le demande. La caméra est facultative.';
$string['view_intro'] = 'Posez vos questions à voix haute sur le cours : le jumeau vous répond à l\'oral et affiche les documents du cours sur lesquels il s\'appuie.';
$string['view_transcript'] = 'Votre enseignant garde les transcriptions écrites des conversations de cette activité.';
$string['voiceonly'] = 'voix seule';
