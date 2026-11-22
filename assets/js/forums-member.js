/**
 * SMSTunnel forums module: the panel in a member's profile.
 *
 * The panel sits inside a form of the forum plugin, so it has no form of its own, its fields have no name and the
 * Enter key is kept from submitting the outer form.
 *
 * @package SMSTunnel
 */

(function () {
    'use strict';

    var config = window.smstunnelForums || {};
    var i18n = config.i18n || {};

    function post(action, data, done) {
        var body = 'action=' + encodeURIComponent(action) + '&nonce=' + encodeURIComponent(config.nonce || '');
        Object.keys(data).forEach(function (key) {
            body += '&' + encodeURIComponent(key) + '=' + encodeURIComponent(data[key]);
        });

        var xhr = new XMLHttpRequest();
        xhr.open('POST', config.ajaxUrl, true);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.timeout = 30000;
        xhr.onload = function () {
            var res = null;
            try {
                res = JSON.parse(xhr.responseText);
            } catch (e) {
                res = null;
            }
            done(res);
        };
        xhr.onerror = xhr.ontimeout = function () {
            done(null);
        };
        xhr.send(body);
    }

    function setUp(panel) {
        var find = function (name) {
            return panel.querySelector('.smstunnel-forums-' + name);
        };
        var setBox = find('set');
        var codeBox = find('code');
        var savedBox = find('saved');
        var phone = find('phone');
        var code = find('code-input');
        var sendBtn = find('send');
        var confirmBtn = find('confirm');
        var offBtn = find('off');
        var onBtn = find('on');
        var removeBtn = find('remove');
        var number = find('number');
        var status = find('status');
        var message = find('message');

        function say(text, isError) {
            message.textContent = text || '';
            message.classList.toggle('is-error', !!isError);
        }

        function show(state) {
            panel.setAttribute('data-state', state);
            setBox.hidden = state !== 'none';
            savedBox.hidden = state === 'none';
            if (state !== 'none') {
                codeBox.hidden = true;
            }
            offBtn.hidden = state !== 'on';
            onBtn.hidden = state !== 'off';
            status.textContent = state === 'on' ? i18n.on : i18n.off;
        }

        function run(button, action, data, onSuccess) {
            button.disabled = true;
            say(i18n.working);
            post(action, data, function (res) {
                button.disabled = false;
                if (!res || !res.data) {
                    say(i18n.error, true);
                    return;
                }
                say(res.data.message, !res.success);
                if (res.success) {
                    onSuccess(res.data);
                }
            });
        }

        // Enter inside the panel presses the panel's button, not the forum's "Save" button.
        function enterPresses(input, button) {
            input.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    button.click();
                }
            });
        }
        enterPresses(phone, sendBtn);
        enterPresses(code, confirmBtn);

        sendBtn.addEventListener('click', function () {
            run(sendBtn, 'smstunnel_forums_send_code', { phone: phone.value }, function () {
                codeBox.hidden = false;
                code.focus();
            });
        });

        confirmBtn.addEventListener('click', function () {
            run(confirmBtn, 'smstunnel_forums_confirm', { code: code.value }, function (data) {
                number.textContent = data.number || '';
                code.value = '';
                phone.value = '';
                show(data.state);
            });
        });

        offBtn.addEventListener('click', function () {
            run(offBtn, 'smstunnel_forums_state', { state: 'off' }, function (data) {
                show(data.state);
            });
        });

        onBtn.addEventListener('click', function () {
            run(onBtn, 'smstunnel_forums_state', { state: 'on' }, function (data) {
                show(data.state);
            });
        });

        removeBtn.addEventListener('click', function () {
            // eslint-disable-next-line no-alert
            if (!window.confirm(i18n.remove)) {
                return;
            }
            run(removeBtn, 'smstunnel_forums_remove', {}, function (data) {
                number.textContent = '';
                show(data.state);
            });
        });
    }

    function setUpAll() {
        Array.prototype.forEach.call(document.querySelectorAll('.smstunnel-forums-panel'), function (panel) {
            if (!panel.getAttribute('data-ready')) {
                panel.setAttribute('data-ready', '1');
                setUp(panel);
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        setUpAll();

        // wpForo loads its profile tabs after the page.
        if (window.MutationObserver) {
            new MutationObserver(setUpAll).observe(document.body, { childList: true, subtree: true });
        }
    });
})();
