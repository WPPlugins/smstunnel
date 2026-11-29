/**
 * SMSTunnel Two Factor method: the user's own number, in their profile.
 *
 * The panel sits inside WordPress' profile form, so it has no form of its own, its fields have no name and the Enter
 * key is kept from submitting the profile.
 *
 * @package SMSTunnel
 */

(function () {
    'use strict';

    var config = window.smstunnelTwoFactor || {};
    var i18n = config.i18n || {};
    var panel = document.querySelector('.smstunnel-two-factor');

    if (!panel) {
        return;
    }

    function find(name) {
        return panel.querySelector('.smstunnel-two-factor-' + name);
    }

    var savedBox = find('saved');
    var setBox = find('set');
    var codeBox = find('code');
    var phone = find('phone');
    var code = find('input');
    var message = find('message');

    function say(text, isError) {
        message.textContent = text || '';
        message.classList.toggle('is-error', !!isError);
    }

    function post(button, action, data, onSuccess) {
        var body = 'action=' + encodeURIComponent('smstunnel_two_factor_' + action) + '&nonce=' + encodeURIComponent(config.nonce || '');
        Object.keys(data).forEach(function (key) {
            body += '&' + encodeURIComponent(key) + '=' + encodeURIComponent(data[key]);
        });

        button.disabled = true;
        say(i18n.working);

        var xhr = new XMLHttpRequest();
        xhr.open('POST', config.ajaxUrl, true);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.timeout = 40000;
        xhr.onload = function () {
            var res = null;
            try {
                res = JSON.parse(xhr.responseText);
            } catch (e) {
                res = null;
            }
            button.disabled = false;
            if (!res || !res.data) {
                say(i18n.error, true);
                return;
            }
            say(res.data.message, !res.success);
            if (res.success) {
                onSuccess(res.data);
            }
        };
        xhr.onerror = xhr.ontimeout = function () {
            button.disabled = false;
            say(i18n.error, true);
        };
        xhr.send(body);
    }

    // Enter inside the panel presses the panel's button, not "Update Profile".
    function enterPresses(input, button) {
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                button.click();
            }
        });
    }
    enterPresses(phone, find('send'));
    enterPresses(code, find('confirm'));

    find('send').addEventListener('click', function () {
        post(this, 'send', { phone: phone.value }, function () {
            codeBox.hidden = false;
            code.value = '';
            code.focus();
        });
    });

    find('confirm').addEventListener('click', function () {
        post(this, 'confirm', { code: code.value }, function (data) {
            find('number').textContent = data.number;
            savedBox.hidden = false;
            setBox.hidden = true;
            codeBox.hidden = true;
            phone.value = '';
            code.value = '';
        });
    });

    find('change').addEventListener('click', function () {
        setBox.hidden = false;
        phone.focus();
    });

    find('remove').addEventListener('click', function () {
        if (!window.confirm(i18n.remove)) {
            return;
        }
        post(this, 'remove', {}, function () {
            var box = document.getElementById('enabled-SMSTunnel_Two_Factor_Provider');
            if (box) {
                box.checked = false;
            }
            savedBox.hidden = true;
            setBox.hidden = false;
            codeBox.hidden = true;
        });
    });
})();
