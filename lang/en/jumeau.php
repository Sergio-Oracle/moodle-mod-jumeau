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
 * Strings for mod_jumeau.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['agent_admin'] = 'RAGFlow agent: administrator';
$string['agent_desc'] = 'Agent id in RAGFlow (in the address of the agent\'s page). Leave empty when this role has no agent.';
$string['agent_enseignant'] = 'RAGFlow agent: teacher';
$string['agent_etudiant'] = 'RAGFlow agent: student';
$string['agents_actiongone'] = 'This change is no longer available: it was already handled or it expired (10 minutes). Ask the assistant again if needed.';
$string['agents_ai'] = 'The assistant is an artificial intelligence. It can be wrong: check important information. It acts with your Moodle rights, and no change is made without your confirmation.';
$string['agents_assistant'] = 'Assistant';
$string['agents_badquestion'] = 'Write a question of at most 4,000 characters.';
$string['agents_cancel'] = 'Cancel';
$string['agents_cancelled'] = 'Change cancelled: nothing was modified.';
$string['agents_confirm'] = 'Confirm';
$string['agents_done'] = 'Done: the change was saved in Moodle.';
$string['agents_end'] = 'End the session';
$string['agents_ended'] = 'Session ended. A new session will open with your next question.';
$string['agents_error'] = 'The request did not go through. Try again in a moment.';
$string['agents_failed'] = 'The assistant could not answer for now. Try again in a moment.';
$string['agents_intro_admin'] = 'Ask about the platform or request an administration action: courses, categories, accounts, enrolments, groups, grades, competencies.';
$string['agents_intro_enseignant'] = 'Ask about your courses or request an action: quizzes and questions, assignments and grades, groups, enrolments, forums, calendar.';
$string['agents_intro_etudiant'] = 'Ask about your courses: content, assignments, grades, quizzes, calendar, forums. The assistant only sees what Moodle lets you see.';
$string['agents_missing_rest'] = 'The REST protocol is not enabled (Site administration > Server > Web services > Manage protocols).';
$string['agents_missing_settings'] = 'The settings below are incomplete: MCP server address and key, RAGFlow address and key ("Course documents" section), and at least one agent.';
$string['agents_missing_webservices'] = 'Web services are not enabled on this site (Site administration > Advanced features).';
$string['agents_moodlerefused'] = 'Moodle refused the change: {$a}';
$string['agents_noanswer'] = 'The assistant gave no answer. Rephrase your question.';
$string['agents_norole'] = 'No assistant is set up for your role on this site.';
$string['agents_notadmin'] = 'The administration assistant is for site administrators only.';
$string['agents_notconfigured'] = 'The Moodle assistant is not set up on this site yet (MCP server and RAGFlow agents, in the plugin settings).';
$string['agents_notprepared'] = 'I could not prepare this change. Rephrase your request or try again in a moment.';
$string['agents_off'] = 'The Moodle assistant is not turned on in this activity.';
$string['agents_open'] = 'Open the Moodle assistant';
$string['agents_open_desc'] = 'Written conversation with an assistant that looks things up in Moodle for you and prepares the changes you confirm.';
$string['agents_pending'] = 'Change to confirm';
$string['agents_pending_destructive'] = 'Deletion to confirm';
$string['agents_placeholder'] = 'Your question, for example: which assignments are due this week?';
$string['agents_question'] = 'Your question';
$string['agents_send'] = 'Send';
$string['agents_status_missing'] = 'The Moodle assistant cannot be used yet:';
$string['agents_status_ready'] = 'The Moodle assistant is ready. It is then turned on activity by activity.';
$string['agents_thinking'] = 'The assistant is looking…';
$string['agents_title'] = 'Moodle assistant';
$string['agents_unavailable'] = 'The assistant service is temporarily unavailable. Try again in a moment.';
$string['agents_you'] = 'You';
$string['agentsoption'] = 'Offer the Moodle assistant';
$string['agentsoption_help'] = 'Adds to the activity a written conversation with an assistant that looks things up in Moodle and prepares changes with the person\'s rights: student, teacher or administrator agent depending on the role. No change is made without a click on "Confirm". Off by default.';
$string['back'] = 'Back to the activity';
$string['cachedef_portraits'] = 'Photos of the twins';
$string['completiondetail:minutes'] = 'Talk with the twin for {$a} minutes';
$string['completionminutes'] = 'Minutes of conversation required:';
$string['completionminutesgroup'] = 'Conversation time';
$string['contact'] = 'Teacher\'s contact details';
$string['contact_help'] = 'Given by the twin only when a student asks how to reach the teacher (e-mail address, phone...), never on its own initiative. Pre-filled with your address when the activity is created; leave empty and the twin answers that it cannot give them.';
$string['conversation'] = 'Conversation with the teacher\'s twin';
$string['conversations'] = 'Students\' conversations';
$string['dataset_description'] = 'Documents of Moodle course {$a} (sent by the teacher\'s twin activity).';
$string['diag_component'] = 'RAGFlow component "{$a}" is failing';
$string['diag_nodefaultembedding'] = 'No default embedding model is defined in RAGFlow.';
$string['diag_noembedding'] = 'No embedding model is available in RAGFlow: documents cannot be indexed.';
$string['error_badkey'] = 'The API key was refused by RAGFlow.';
$string['error_badurl'] = 'Invalid address (expected http(s)://host[:port]).';
$string['error_badurl_platform'] = 'Invalid platform address (expected https://host).';
$string['error_blocked'] = 'Moodle\'s HTTP security blocks this address ({$a}). In Site administration > General > Security > HTTP security, remove the host from the blocked hosts or add the port to the allowed ports, then try again.';
$string['error_download'] = 'Download of {$a->url} failed: {$a->detail}';
$string['error_encrypt'] = 'The key could not be encrypted, so it was not saved: {$a}';
$string['error_engine'] = 'RAGFlow error (HTTP {$a}).';
$string['error_indexfailed'] = 'Indexing failed.';
$string['error_media'] = 'Turning this media into text failed: {$a}';
$string['error_minutes'] = 'Enter a number of minutes greater than zero.';
$string['error_noplatform'] = 'The Jumeaux platform is not configured yet (Site administration > Plugins > Activity modules > Teacher\'s twin).';
$string['error_notconfigured'] = 'No RAGFlow server is configured: the twin answers without the course documents.';
$string['error_notext'] = 'No usable text, even with OCR.';
$string['error_notplatform'] = 'Unexpected answer (HTTP {$a}): is this really a Jumeaux platform?';
$string['error_notragflow'] = 'Unexpected answer (HTTP {$a}): is this really RAGFlow?';
$string['error_password'] = 'Password-protected file: replace it in the course with an unprotected version. Detail: {$a}';
$string['error_platform'] = 'Jumeaux platform error (HTTP {$a}).';
$string['error_platformkey'] = 'The API key was refused by the Jumeaux platform (revoked or mistyped).';
$string['error_platformunreachable'] = 'The Jumeaux platform cannot be reached: {$a}';
$string['error_rawmedia'] = 'RAGFlow could not index the original file (check that a default vision model and a default speech-to-text model are set in RAGFlow, Model providers): {$a}';
$string['error_retention'] = 'The retention period cannot be negative.';
$string['error_start'] = 'The conversation could not start. Try again in a moment; if it persists, tell your teacher.';
$string['error_toolarge'] = 'file larger than the maximum media size';
$string['error_transient'] = 'Indexing engine overloaded (retried {$a->n} times without success). Detail: {$a->detail}';
$string['error_unreachable'] = 'RAGFlow cannot be reached: {$a}';
$string['error_verify'] = 'Nothing saved for the key: {$a}';
$string['event_conversation_started'] = 'Conversation started';
$string['extensions'] = 'File types indexed';
$string['extensions_desc'] = 'Extensions sent to RAGFlow, separated by commas. Book chapters and pages are always sent.';
$string['includehidden'] = 'Include hidden content';
$string['includehidden_desc'] = 'Also index activities and sections hidden from students (drafts, answer keys). Not recommended: the twin could quote them.';
$string['includerestricted'] = 'Include restricted content';
$string['includerestricted_desc'] = 'Also index content with access restrictions (group, date, grade). The twin cannot apply these restrictions.';
$string['indexlinks'] = 'Index linked videos and media';
$string['indexlinks_desc'] = 'URL activities, links and players inserted in Pages and Books: a link to a video, audio or image file is downloaded by Moodle (with its HTTP security rules) and treated like a media of the course; a YouTube, Vimeo or Dailymotion video is indexed by its title, author and description, as these sites do not give the content of their videos to servers (to make it readable, add the video file or its subtitles, .vtt or .srt, to the course).';
$string['jumeau:addinstance'] = 'Add a teacher\'s twin activity';
$string['jumeau:managetwin'] = 'Create or manage one\'s twin on the platform';
$string['jumeau:talk'] = 'Talk with the twin';
$string['jumeau:view'] = 'View the twin activity';
$string['jumeau:viewreports'] = 'View the conversations report';
$string['jumeauxerror'] = '{$a}';
$string['jumeauxkey'] = 'Platform API key';
$string['jumeauxkey_desc'] = 'Created on the platform by an administrator account (Lab > API keys): such a key can offer every teacher\'s twin and give teachers a sign-in link. Stored encrypted; leave empty to keep the current key.';
$string['jumeauxurl'] = 'Jumeaux platform address';
$string['jumeauxurl_desc'] = 'For example https://twins.example.edu.';
$string['keyhint'] = 'Current key ends with …{$a}.';
$string['linktext_author'] = 'Author: {$a->author} ({$a->site})';
$string['linktext_description'] = 'Description: {$a}';
$string['linktext_note'] = 'Only the title, author and description of this online video are known; its content (speech, images) was not transcribed.';
$string['linktext_title'] = 'Online video given in the course: "{$a->title}"';
$string['linktext_where'] = 'Address: {$a->url} (in "{$a->activity}", {$a->section})';
$string['managetwin'] = 'Create or manage my twin';
$string['managetwin_help'] = 'Opens the Jumeaux platform, already signed in with your Moodle identity: record your voice and upload a photo or a short video (with your consent). Then come back here and reload the page to choose your twin.';
$string['maxfilemb'] = 'Maximum file size (MB)';
$string['maxfilemb_desc'] = 'Larger files are not sent.';
$string['maxmediamb'] = 'Maximum size of a video, audio recording or image (MB)';
$string['maxmediamb_desc'] = 'Larger media are not sent. The platform accepts up to 600 MB per media.';
$string['maxuploads'] = 'Files sent per course and per pass';
$string['maxuploads_desc'] = 'The scheduled task sends at most this many files per course every 10 minutes, so that a large course does not hold the cron.';
$string['mcpiprestriction'] = 'MCP server address for the tokens';
$string['mcpiprestriction_desc'] = 'IP address (or range) the MCP server calls Moodle from. The one-hour tokens created for the agents only work from that address. Leave empty for no restriction.';
$string['mcpkey'] = 'Plugin key for the MCP server';
$string['mcpkey_desc'] = 'MCP_PLUGIN_KEY of the Moodle MCP server. It is stored encrypted and never displayed again; leave the field empty to keep the current key.';
$string['mcpurl'] = 'Moodle MCP server address';
$string['mcpurl_desc'] = 'For example https://moodle-mcp.example.edu (without /etudiant/mcp).';
$string['mediaextensions'] = 'Media turned into text';
$string['mediaextensions_desc'] = 'Videos, audio recordings, images and H5P activities of the courses, comma separated. The Jumeaux platform transcribes the speech (timestamped), describes the slides shown in videos and the images, reads the texts, questions and media of H5P activities, then the text is indexed like a document. Leave empty to ignore media.';
$string['mediakind_audio'] = 'audio';
$string['mediakind_h5p'] = 'interactive activity';
$string['mediakind_image'] = 'image';
$string['mediakind_onlinevideo'] = 'online video';
$string['mediakind_subtitles'] = 'subtitles';
$string['mediakind_video'] = 'video';
$string['messageprovider:teacherreply'] = 'Your teacher\'s answer to a question asked to their twin';
$string['minimagekb'] = 'Smallest image inserted in a page (KB)';
$string['minimagekb_desc'] = 'Images inserted in the text of Pages and Books that are lighter than this are left out (icons, bullets, decorations). Images of File and Folder activities are always sent.';
$string['modulename'] = 'Teacher\'s twin';
$string['modulename_help'] = 'The students talk aloud with a digital twin of their teacher (voice and, when available, animated face), an AI that answers from the course documents and shows its sources. The teacher sees figures and the questions the course did not answer; transcripts only if enabled.';
$string['modulenameplural'] = 'Teacher\'s twins';
$string['noinstances'] = 'No twin activity in this course.';
$string['notify_answer'] = 'Answer from {$a}';
$string['notify_footer'] = 'The answer also shows in your conversation with the twin.';
$string['notify_intro'] = '{$a->teacher} answered the question you asked their twin (activity "{$a->activity}").';
$string['notify_question'] = 'Your question';
$string['notify_small'] = '{$a->teacher} answered your question "{$a->question}"';
$string['notify_subject'] = 'Your teacher answered your question';
$string['pluginadministration'] = 'Teacher\'s twin administration';
$string['pluginname'] = 'Teacher\'s twin';
$string['privacy:metadata:agents'] = 'The Moodle assistant sends the question to the RAGFlow agent of your role and opens a one-hour session on the Moodle MCP server, which looks things up in Moodle with your rights.';
$string['privacy:metadata:agents:firstname'] = 'Your first name, so that the assistant can address you.';
$string['privacy:metadata:agents:question'] = 'The written question.';
$string['privacy:metadata:agents:token'] = 'A Moodle token in your name, valid one hour, kept encrypted by the MCP server during the session.';
$string['privacy:metadata:jumeau_agent'] = 'Session open with the Moodle assistant (one hour at most).';
$string['privacy:metadata:jumeau_agent:expires'] = 'End of the session.';
$string['privacy:metadata:jumeau_agent:history'] = 'The last exchanges of the conversation, encrypted, deleted with the session.';
$string['privacy:metadata:jumeau_agent:role'] = 'Role of the assistant (student, teacher or administrator).';
$string['privacy:metadata:jumeau_agent:userid'] = 'The person using the assistant.';
$string['privacy:metadata:jumeau_conv'] = 'Conversations started by a student, with their figures.';
$string['privacy:metadata:jumeau_conv:duration'] = 'Duration of the conversation.';
$string['privacy:metadata:jumeau_conv:sessionid'] = 'Identifier of the conversation on the Jumeaux platform.';
$string['privacy:metadata:jumeau_conv:timecreated'] = 'When the conversation started.';
$string['privacy:metadata:jumeau_conv:turns'] = 'Number of questions asked.';
$string['privacy:metadata:jumeau_conv:userid'] = 'The student.';
$string['privacy:metadata:jumeaux'] = 'The Jumeaux platform runs the conversation (speech recognition, answer, voice and face of the twin).';
$string['privacy:metadata:jumeaux:contact'] = 'The teacher\'s contact details entered in the activity, given by the twin only to a student who asks for them.';
$string['privacy:metadata:jumeaux:exchanges'] = 'Questions (for the statistics) and, only if the activity keeps transcripts, the answers.';
$string['privacy:metadata:jumeaux:learner_name'] = 'First name, so that the twin addresses the student.';
$string['privacy:metadata:jumeaux:learner_ref'] = 'Opaque reference of the student (not the e-mail address).';
$string['privacy:metadata:jumeaux:replier_name'] = 'Name of the teacher answering a question, shown to the student who asked it.';
$string['privacy:metadata:jumeaux:speech'] = 'The student\'s voice (and camera if switched on) during the conversation, analysed and never recorded.';
$string['ragflowerror'] = '{$a}';
$string['ragflowkey'] = 'RAGFlow API key';
$string['ragflowkey_desc'] = 'Stored encrypted; also sent to the platform for each conversation (encrypted there and deleted at its end) so that the twin can search the course. Leave empty to keep the current key.';
$string['ragflowurl'] = 'RAGFlow address';
$string['ragflowurl_desc'] = 'Must be reachable from this Moodle server AND from the Jumeaux platform. For example https://rag.example.edu.';
$string['rawmedia'] = 'Also send the original media to RAGFlow';
$string['rawmedia_desc'] = 'Besides the text made by the Jumeaux platform, the original image, audio or video file is added to the course knowledge base so that RAGFlow indexes it with its own models: images (OCR, then the default vision model), audio (default speech-to-text model), videos (default vision model). Formats RAGFlow does not read (webm, m4a, opus...) are only sent as text. Without these models in RAGFlow, the copy fails without affecting the text.';
$string['reply_asked'] = 'asked {$a} times';
$string['reply_empty'] = 'Write an answer before sending it.';
$string['reply_label'] = 'Your answer';
$string['reply_placeholder'] = 'Your answer to this question';
$string['reply_send'] = 'Send the answer';
$string['reply_sent'] = 'Answer sent: it shows in the student\'s conversation ({$a} student(s) notified).';
$string['reply_status'] = 'Sent on {$a->at} · read by {$a->seen} of {$a->total}';
$string['reply_toggle'] = 'Answer this question';
$string['reply_update'] = 'Change the answer';
$string['reply_yours'] = 'Your answer:';
$string['report'] = 'Conversations report';
$string['report_duration'] = '{$a} min';
$string['report_locked'] = 'A synchronisation is already running for this course.';
$string['report_nocourse'] = 'Unknown course.';
$string['report_none'] = 'Nothing yet.';
$string['report_notcovered'] = 'not in the course';
$string['report_notranscript'] = 'Transcripts are not kept for this activity (activity settings, "Keep transcripts").';
$string['report_sources'] = 'Sources: {$a}';
$string['report_transcripts'] = 'Transcripts';
$string['report_unanswered'] = 'Questions the course did not answer';
$string['report_unanswered_help'] = 'Anonymous. What students looked for in vain in the course documents: ideas to complete the course. You can answer them: your answer shows in the conversation of each student who asked (during their conversation, or the next one) and they get a notification, without you knowing who asked.';
$string['retentiondays'] = 'Keep conversations for (days)';
$string['retentiondays_help'] = 'After this period, the questions and answers are deleted on the platform; Moodle keeps only the figures (duration, number of questions) used for completion. 0 keeps them until the activity is deleted.';
$string['reuseprovider'] = 'Reuse the course documents already indexed by the RAGFlow AI provider';
$string['reuseprovider_desc'] = 'If the aiprovider_ragflow plugin is installed, uses the same RAGFlow server and already indexes a course, its knowledge base is used instead of sending the course a second time. This plugin works alone otherwise.';
$string['settings_agents'] = 'Moodle assistant (optional)';
$string['settings_agents_desc'] = 'Optional feature: leave this section empty if you have no Moodle MCP server, the twin works without it. When filled in, RAGFlow agents (student, teacher, administrator) use the Moodle MCP server\'s tools with the rights of the person asking. The plugin then creates, on first use, the "Agents Jumeaux" web service and a one-hour token per person. The assistant is then turned on activity by activity. Web services and the REST protocol must be enabled, and users need the "webservice/rest:use" capability.';
$string['settings_platform'] = 'Jumeaux platform';
$string['settings_platform_desc'] = 'The platform that runs the twins (voice, face, conversation). Allow its address in Moodle\'s HTTP security if needed.';
$string['settings_rag'] = 'Course documents (RAGFlow)';
$string['settings_rag_desc'] = 'The courses that contain a twin activity are indexed in RAGFlow (one knowledge base per course); the twin answers from them and shows its sources. Without RAGFlow, the twin answers without the course documents.';
$string['start'] = 'Open the conversation';
$string['stat_conversations'] = 'conversations';
$string['stat_minutes'] = 'minutes of conversation';
$string['stat_questions'] = 'questions';
$string['stat_students'] = 'students';
$string['stat_unanswered'] = 'questions outside the course';
$string['stat_voiceonly'] = 'in voice only (face busy)';
$string['state_documents'] = 'Course documents for the twin: {$a->ready} ready, {$a->indexing} being indexed, {$a->failed} failed.';
$string['state_nocourse'] = 'This activity does not use the course documents.';
$string['state_provider'] = '(indexed by the RAGFlow AI provider)';
$string['task_cleanup_agents'] = 'End of the expired Moodle assistant sessions';
$string['task_pull_sessions'] = 'Twin conversations: figures and retention';
$string['task_refresh_status'] = 'Twin: indexing state of the course documents';
$string['task_sync_courses'] = 'Twin: send the course documents to RAGFlow';
$string['teacherpanel'] = 'For the teacher';
$string['transcript'] = 'Keep transcripts';
$string['transcript_help'] = 'Off: you see figures and, anonymously, the questions the course did not answer. On: you also see each conversation, student by student; students are told before they start.';
$string['twin'] = 'Twin';
$string['twin_help'] = 'The digital twins of the teachers of this course (yours included), created on the Jumeaux platform.';
$string['twin_voiceonly'] = '- voice only, no face yet';
$string['usecourse'] = 'Answer from the course documents';
$string['usecourse_help'] = 'The twin searches the course\'s files, books and pages (indexed in RAGFlow), answers from them and shows its sources; when the course does not cover a question, it says so.';
$string['view_ai'] = 'This twin is an artificial intelligence with your teacher\'s voice and face. It answers from the course documents and can make mistakes: check important points with your teacher.';
$string['view_devices'] = 'Allow the microphone when your browser asks. The camera is optional.';
$string['view_intro'] = 'Ask your questions aloud about the course: the twin answers you orally and shows the course documents it relies on.';
$string['view_transcript'] = 'Your teacher keeps the written transcripts of the conversations of this activity.';
$string['voiceonly'] = 'voice only';
