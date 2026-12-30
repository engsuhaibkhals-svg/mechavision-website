/* Mechavision Support — front-end behaviour.
 *
 * HONEST NOTE: live chat here is polling-based. The browser asks the
 * server for new messages every few seconds (fetch + setInterval);
 * there is no WebSocket. That keeps the module runnable on plain
 * PHP/MySQL hosting with no background daemon, at the cost of a
 * couple of seconds of latency.
 */
(function () {
    'use strict';
    var POLL_MS = 3000;
    /* ---------------- Toasts ---------------- */
    function toast(message, ok) {
        var box = document.querySelector('.sup-toasts');
        if (!box) {
            box = document.createElement('div');
            box.className = 'sup-toasts';
            document.body.appendChild(box);
        }
        var el = document.createElement('div');
        el.className = 'sup-toast' + (ok ? ' ok' : '');
        el.textContent = message;
        box.appendChild(el);
        setTimeout(function () { el.remove(); }, 4200);
    }
    window.supToast = toast;
    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }
    /* ---------------- Copy ticket code ---------------- */
    document.querySelectorAll('[data-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var text = btn.getAttribute('data-copy');
            var done = function () { toast(btn.getAttribute('data-copied') || 'Copied.', true); };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done, done);
            } else {
                var ta = document.createElement('textarea');
                ta.value = text;
                document.body.appendChild(ta);
                ta.select();
                try { document.execCommand('copy'); } catch (e) { /* clipboard unavailable */ }
                ta.remove();
                done();
            }
        });
    });
    /* ---------------- Confirm deletes ---------------- */
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                ev.preventDefault();
            }
        });
    });
    /* ---------------- Queue filters auto-submit ---------------- */
    var filterForm = document.querySelector('form[data-autofilter]');
    if (filterForm) {
        filterForm.querySelectorAll('select').forEach(function (sel) {
            sel.addEventListener('change', function () { filterForm.submit(); });
        });
        var search = filterForm.querySelector('input[type="search"]');
        if (search) {
            var t = null;
            search.addEventListener('input', function () {
                clearTimeout(t);
                t = setTimeout(function () { filterForm.submit(); }, 700);
            });
        }
    }
    /* ---------------- Character counters ---------------- */
    document.querySelectorAll('[data-charcount]').forEach(function (field) {
        var out = document.querySelector(field.getAttribute('data-charcount'));
        if (!out) return;
        var update = function () { out.textContent = field.value.length; };
        field.addEventListener('input', update);
        update();
    });
    /* ---------------- Star rating ---------------- */
    document.querySelectorAll('.sup-stars').forEach(function (wrap) {
        var input = wrap.parentElement.querySelector('input[name="score"]');
        var buttons = wrap.querySelectorAll('button[data-score]');
        function paint(n) {
            buttons.forEach(function (b) {
                b.classList.toggle('on', parseInt(b.getAttribute('data-score'), 10) <= n);
            });
        }
        buttons.forEach(function (b) {
            b.addEventListener('click', function () {
                var n = parseInt(b.getAttribute('data-score'), 10);
                if (input) input.value = n;
                paint(n);
            });
            b.addEventListener('mouseenter', function () {
                paint(parseInt(b.getAttribute('data-score'), 10));
            });
        });
        wrap.addEventListener('mouseleave', function () {
            paint(input ? parseInt(input.value || '0', 10) : 0);
        });
        paint(input ? parseInt(input.value || '0', 10) : 0);
    });
    /* ---------------- Canned reply insertion (admin) ---------------- */
    var cannedSelect = document.querySelector('[data-canned-select]');
    if (cannedSelect) {
        cannedSelect.addEventListener('change', function () {
            var opt = cannedSelect.options[cannedSelect.selectedIndex];
            var body = opt ? opt.getAttribute('data-body') : '';
            var target = document.querySelector(cannedSelect.getAttribute('data-canned-select'));
            if (body && target) {
                target.value = target.value ? target.value + '\n' + body : body;
                target.focus();
                var used = document.querySelector('input[name="canned_id"]');
                if (used) used.value = opt.value;
            }
            cannedSelect.selectedIndex = 0;
        });
    }
    /* ---------------- Knowledge suggestions while typing ----------------
       Debounced fetch to index.php?api=kb&q=... ; renders FAQ items.   */
    var subject = document.querySelector('[data-kb-suggest]');
    if (subject) {
        var box = document.querySelector(subject.getAttribute('data-kb-suggest'));
        var timer = null;
        subject.addEventListener('input', function () {
            clearTimeout(timer);
            var q = subject.value.trim();
            if (q.length < 3) { if (box) box.innerHTML = ''; return; }
            timer = setTimeout(function () {
                fetch('index.php?api=kb&q=' + encodeURIComponent(q), {
                    headers: { 'Accept': 'application/json' }
                })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (!box) return;
                        if (!data.items || !data.items.length) { box.innerHTML = ''; return; }
                        var html = '<p class="sup-hint">' + esc(data.label) + '</p>';
                        data.items.forEach(function (item) {
                            html += '<details class="sup-faq-item"><summary>' + esc(item.q) +
                                '</summary><div class="ans">' + esc(item.a) + '</div></details>';
                        });
                        box.innerHTML = html;
                    })
                    .catch(function () { /* suggestions are best-effort */ });
            }, 450);
        });
    }
    /* ---------------- FAQ live search ---------------- */
    var faqSearch = document.querySelector('[data-faq-search]');
    if (faqSearch) {
        var list = document.querySelector(faqSearch.getAttribute('data-faq-search'));
        var ft = null;
        faqSearch.addEventListener('input', function () {
            clearTimeout(ft);
            ft = setTimeout(function () {
                var q = faqSearch.value.trim();
                fetch('index.php?api=kb&q=' + encodeURIComponent(q) + '&limit=20', {
                    headers: { 'Accept': 'application/json' }
                })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (!list) return;
                        if (!data.items || !data.items.length) {
                            list.innerHTML = '<p class="sup-empty">' + esc(data.empty || '—') + '</p>';
                            return;
                        }
                        list.innerHTML = data.items.map(function (item) {
                            return '<details class="sup-faq-item"><summary>' + esc(item.q) +
                                '</summary><div class="ans">' + esc(item.a) + '</div></details>';
                        }).join('');
                    })
                    .catch(function () { /* keep server-rendered list */ });
            }, 400);
        });
    }
    /* ---------------- Live chat (polling) ----------------
       Markup contract (visitor page and admin page):
         <div class="sup-chat-box" data-chat
              data-endpoint="index.php" | "admin.php"
              data-session="123"          (admin only)
              data-me="visitor" | "agent"
              data-csrf="...">
           <div class="sup-chat-log"></div>
           <form class="sup-chat-form"><input name="body">...</form>
         </div>
       Poll: GET  endpoint?api=chat_poll[&session=ID]&since=LAST_ID
       Send: POST endpoint?api=chat_send  (csrf, body[, session])
       Response: {ok, status, position, wait_minutes, agent_name,
                  messages:[{id,sender,name,body,at}]}              */
    document.querySelectorAll('[data-chat]').forEach(function (box) {
        var endpoint = box.getAttribute('data-endpoint') || 'index.php';
        var sessionId = box.getAttribute('data-session') || '';
        var me = box.getAttribute('data-me') || 'visitor';
        var csrf = box.getAttribute('data-csrf') || '';
        var log = box.querySelector('.sup-chat-log');
        var form = box.querySelector('.sup-chat-form');
        var input = form ? form.querySelector('input[name="body"]') : null;
        var statusEl = box.querySelector('[data-chat-status]');
        var lastId = 0;
        var ended = false;
        var failures = 0;
        function scrollDown() {
            if (log) log.scrollTop = log.scrollHeight;
        }
        function render(messages) {
            (messages || []).forEach(function (m) {
                if (m.id <= lastId) return;
                lastId = m.id;
                var div = document.createElement('div');
                var cls = m.sender === 'system' ? 'system'
                    : (m.sender === me ? 'mine' : 'theirs');
                div.className = 'sup-bubble ' + cls;
                if (m.sender !== 'system') {
                    var who = document.createElement('span');
                    who.className = 'who';
                    who.textContent = m.name + ' · ' + m.at;
                    div.appendChild(who);
                }
                div.appendChild(document.createTextNode(m.body));
                log.appendChild(div);
            });
            scrollDown();
        }
        function renderStatus(data) {
            if (!statusEl) return;
            var text = '';
            if (data.status === 'waiting') {
                text = statusEl.getAttribute('data-waiting') || 'Waiting…';
                if (data.position) {
                    text += ' #' + data.position;
                    if (data.wait_minutes) text += ' · ~' + data.wait_minutes + 'm';
                }
            } else if (data.status === 'active') {
                text = (statusEl.getAttribute('data-active') || 'Connected')
                    + (data.agent_name ? ' — ' + data.agent_name : '');
            } else if (data.status === 'ended') {
                text = statusEl.getAttribute('data-ended') || 'Ended';
            }
            statusEl.textContent = text;
            var dot = box.querySelector('.sup-dot');
            if (dot) {
                dot.className = 'sup-dot' + (data.status === 'active' ? ' on'
                    : data.status === 'waiting' ? ' wait' : '');
            }
        }
        function poll() {
            if (ended) return;
            var url = endpoint + '?api=chat_poll&since=' + lastId
                + (sessionId ? '&session=' + encodeURIComponent(sessionId) : '');
            fetch(url, { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    failures = 0;
                    if (!data.ok) return;
                    render(data.messages);
                    renderStatus(data);
                    if (data.status === 'ended') {
                        ended = true;
                        if (input) input.disabled = true;
                        if (form) {
                            var btn = form.querySelector('button');
                            if (btn) btn.disabled = true;
                        }
                    }
                })
                .catch(function () {
                    failures++;
                    // Back off quietly; polling resumes on its own.
                })
                .finally(function () {
                    if (!ended) {
                        setTimeout(poll, failures > 2 ? POLL_MS * 4 : POLL_MS);
                    }
                });
        }
        if (form) {
            form.addEventListener('submit', function (ev) {
                ev.preventDefault();
                var body = input.value.trim();
                if (!body || ended) return;
                input.value = '';
                var fd = new FormData();
                fd.append('csrf', csrf);
                fd.append('body', body);
                if (sessionId) fd.append('session', sessionId);
                fetch(endpoint + '?api=chat_send', { method: 'POST', body: fd })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (data.ok) {
                            render(data.messages);
                        } else {
                            toast(data.error || 'Error', false);
                            input.value = body;
                        }
                    })
                    .catch(function () {
                        toast('Network error', false);
                        input.value = body;
                    });
            });
        }
        poll();
    });
    /* ---------------- Admin chat queue auto-refresh ----------------
       Lightweight: reload only when the waiting count changes, so an
       agent typing a reply is never interrupted mid-sentence.        */
    var queueBadge = document.querySelector('[data-chat-queue-count]');
    if (queueBadge) {
        var known = parseInt(queueBadge.getAttribute('data-chat-queue-count'), 10) || 0;
        setInterval(function () {
            fetch('admin.php?api=chat_queue_count', { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data.ok && data.waiting !== known) {
                        var typing = document.activeElement
                            && (document.activeElement.tagName === 'TEXTAREA'
                                || document.activeElement.tagName === 'INPUT');
                        if (!typing) {
                            window.location.reload();
                        } else {
                            known = data.waiting;
                            toast('Chat queue: ' + data.waiting, true);
                        }
                    }
                })
                .catch(function () { /* next tick retries */ });
        }, 8000);
    }
    /* ---------------- Flash -> toast ---------------- */
    var flash = document.querySelector('[data-flash-toast]');
    if (flash) {
        toast(flash.getAttribute('data-flash-toast'),
            flash.getAttribute('data-flash-toast-ok') === '1');
    }
})();
