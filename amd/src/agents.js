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
 * Moodle assistant page: questions to the agent and decisions on the changes it prepared.
 *
 * @module     mod_jumeau/agents
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([], function() {
    var str = function(id) {
        return M.util.get_string(id, 'mod_jumeau');
    };

    var call = function(cmid, op, params) {
        var body = new URLSearchParams();
        body.append('id', cmid);
        body.append('op', op);
        body.append('sesskey', M.cfg.sesskey);
        Object.keys(params || {}).forEach(function(key) {
            body.append(key, params[key]);
        });
        return fetch(M.cfg.wwwroot + '/mod/jumeau/agents_ajax.php', {
            method: 'POST',
            credentials: 'same-origin',
            body: body
        }).then(function(response) {
            return response.json();
        }).catch(function() {
            return {error: str('agents_error')};
        });
    };

    var bubble = function(log, who, content, html) {
        var item = document.createElement('div');
        item.className = 'p-2 border rounded ' + (who === 'you' ? 'align-self-end bg-light' : 'align-self-start');
        item.style.maxWidth = '90%';
        var label = document.createElement('div');
        label.className = 'small text-muted mb-1';
        label.textContent = str(who === 'you' ? 'agents_you' : 'agents_assistant');
        var text = document.createElement('div');
        if (html) {
            text.innerHTML = content; // Cleaned by Moodle (format_text) on the server.
        } else {
            text.textContent = content;
            text.style.whiteSpace = 'pre-wrap';
        }
        item.appendChild(label);
        item.appendChild(text);
        log.appendChild(item);
        item.scrollIntoView({block: 'nearest'});
        return item;
    };

    var notice = function(log, message, kind) {
        var item = document.createElement('div');
        item.className = 'alert alert-' + (kind || 'info') + ' py-2 mb-0';
        item.setAttribute('role', 'status');
        item.textContent = message;
        log.appendChild(item);
        item.scrollIntoView({block: 'nearest'});
    };

    var showActions = function(cmid, zone, log, actions, status) {
        zone.innerHTML = '';
        (actions || []).forEach(function(action) {
            var card = document.createElement('div');
            card.className = 'border rounded p-3 mb-2 ' + (action.destructive ? 'border-danger' : 'border-primary');
            var title = document.createElement('div');
            title.className = 'fw-bold font-weight-bold mb-1';
            title.textContent = str(action.destructive ? 'agents_pending_destructive' : 'agents_pending');
            var summary = document.createElement('div');
            summary.className = 'mb-2';
            summary.style.whiteSpace = 'pre-wrap';
            summary.textContent = action.summary;
            var yes = document.createElement('button');
            yes.type = 'button';
            yes.className = 'btn btn-sm me-2 mr-2 ' + (action.destructive ? 'btn-danger' : 'btn-primary');
            yes.textContent = str('agents_confirm');
            var no = document.createElement('button');
            no.type = 'button';
            no.className = 'btn btn-sm btn-secondary';
            no.textContent = str('agents_cancel');
            var decide = function(op) {
                yes.disabled = true;
                no.disabled = true;
                if (op === 'confirm') {
                    status.textContent = str('agents_thinking'); // The assistant goes on with the request.
                }
                call(cmid, op, {action: action.id}).then(function(result) {
                    card.remove();
                    if (result.error) {
                        notice(log, result.error, 'warning');
                    } else if (op === 'confirm') {
                        notice(log, result.message, result.done ? 'success' : 'warning');
                        if (result.followup) {
                            bubble(log, 'assistant', result.followup.answer, true);
                            showActions(cmid, zone, log, result.followup.actions, status);
                        }
                    } else {
                        notice(log, str('agents_cancelled'), 'info');
                    }
                    return result;
                }).catch(function() {
                    notice(log, str('agents_error'), 'warning');
                }).then(function() {
                    status.textContent = '';
                    return null;
                });
            };
            yes.addEventListener('click', function() {
                decide('confirm');
            });
            no.addEventListener('click', function() {
                decide('cancel');
            });
            card.appendChild(title);
            card.appendChild(summary);
            card.appendChild(yes);
            card.appendChild(no);
            zone.appendChild(card);
        });
    };

    return {
        /**
         * Activity page of the twin: shows the changes the assistant prepared at the twin's request.
         *
         * @param {Number} cmid Activity.
         */
        voice: function(cmid) {
            var log = document.getElementById('mod-jumeau-agents-log');
            var zone = document.getElementById('mod-jumeau-agents-actions');
            var status = document.getElementById('mod-jumeau-agents-status');
            var seq = 0;
            var busy = false;
            var stop = Date.now() + 3600 * 1000; // Life of the twin's access to the assistant.
            var timer = null;
            var poll = function() {
                if (busy || document.hidden || zone.querySelector('button:disabled')) {
                    return;
                }
                if (Date.now() > stop) {
                    clearInterval(timer);
                    return;
                }
                busy = true;
                call(cmid, 'voice', {seq: seq}).then(function(result) {
                    if (result && result.actions && result.seq > seq) {
                        seq = result.seq;
                        showActions(cmid, zone, log, result.actions, status);
                    }
                    return result;
                }).catch(function() {
                    return null;
                }).then(function() {
                    busy = false;
                    return null;
                });
            };
            timer = setInterval(poll, 4000);
        },

        init: function(cmid) {
            var form = document.getElementById('mod-jumeau-agents-form');
            var input = document.getElementById('mod-jumeau-agents-question');
            var log = document.getElementById('mod-jumeau-agents-log');
            var zone = document.getElementById('mod-jumeau-agents-actions');
            var status = document.getElementById('mod-jumeau-agents-status');
            var end = document.getElementById('mod-jumeau-agents-end');
            var send = form.querySelector('button[type="submit"]');
            var busy = false;

            form.addEventListener('submit', function(e) {
                e.preventDefault();
                var question = input.value.trim();
                if (!question || busy) {
                    return;
                }
                busy = true;
                send.disabled = true;
                bubble(log, 'you', question, false);
                input.value = '';
                status.textContent = str('agents_thinking');
                call(cmid, 'ask', {question: question}).then(function(result) {
                    if (result.error) {
                        notice(log, result.error, 'warning');
                    } else {
                        bubble(log, 'assistant', result.answer, true);
                        showActions(cmid, zone, log, result.actions, status);
                    }
                    return result;
                }).catch(function() {
                    notice(log, str('agents_error'), 'warning');
                }).then(function() {
                    busy = false;
                    send.disabled = false;
                    status.textContent = '';
                    input.focus();
                    return null;
                });
            });

            input.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit'));
                }
            });

            end.addEventListener('click', function() {
                call(cmid, 'end', {}).then(function() {
                    zone.innerHTML = '';
                    notice(log, str('agents_ended'), 'info');
                    return null;
                }).catch(function() {
                    notice(log, str('agents_error'), 'warning');
                });
            });
        }
    };
});
