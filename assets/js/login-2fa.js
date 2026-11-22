/**
 * SMSTunnel Login 2FA JavaScript
 * Supports both WordPress login and WooCommerce My Account login,
 * and wpForo's own login form when the forums module is on
 *
 * @package SMSTunnel
 */

(function() {
    'use strict';

    document.addEventListener('DOMContentLoaded', function() {
        var codeField = document.getElementById('smstunnel_2fa_code');

        // wpForo's own form: only when the server says so (forums module on, wpForo active) and our code field is in it.
        var wpforoForm = (window.smstunnel2FA && window.smstunnel2FA.wpforoForm && codeField && codeField.form
            && codeField.form.getAttribute('name') === 'wpflogin') ? codeField.form : null;

        // Try WordPress login form first, then WooCommerce
        var form = wpforoForm || document.getElementById('loginform') || document.querySelector('form.woocommerce-form-login');
        var userField = wpforoForm ? wpforoForm.querySelector('input[name="log"]') : (document.getElementById('user_login') || document.getElementById('username'));
        var passField = wpforoForm ? wpforoForm.querySelector('input[name="pwd"]') : (document.getElementById('user_pass') || document.getElementById('password'));
        var statusEl = document.getElementById('smstunnel-2fa-status');
        var twoFAField = document.getElementById('smstunnel-2fa-field');
        var rememberDeviceField = document.getElementById('smstunnel-remember-device-field');

        // Submit button: WordPress uses input#wp-submit, WooCommerce uses button.woocommerce-form-login__submit
        var submitBtn = wpforoForm ? wpforoForm.querySelector('input[type="submit"][name="wpforologin"]') : (document.getElementById('wp-submit') || document.querySelector('button.woocommerce-form-login__submit'));

        var codeSent = false;
        var requiresCode = false;
        var currentXhr = null;
        var isWooCommerce = !wpforoForm && !document.getElementById('loginform') && form;

        // For WooCommerce, the button uses textContent instead of value
        var originalBtnText = submitBtn ? (isWooCommerce ? submitBtn.textContent : submitBtn.value) : '';

        var setupToken = '';
        var setupNonce = '';
        var phoneSetupEl = document.getElementById('smstunnel-phone-setup');
        var phoneSetupMsg = document.getElementById('smstunnel-phone-setup-message');
        var phoneInputGroup = document.getElementById('smstunnel-phone-input-group');
        var phoneCodeGroup = document.getElementById('smstunnel-phone-code-group');
        var phoneInput = document.getElementById('smstunnel-phone-input');
        var phoneCodeInput = document.getElementById('smstunnel-phone-code');
        var sendPhoneCodeBtn = document.getElementById('smstunnel-send-phone-code');
        var verifyPhoneCodeBtn = document.getElementById('smstunnel-verify-phone-code');
        var skipPhoneSetupBtn = document.getElementById('smstunnel-skip-phone-setup');

        // Get localized strings
        var i18n = window.smstunnel2FA || {};

        if (!form || !submitBtn) {
            return;
        }

        if (wpforoForm && (!userField || !passField || !statusEl || !twoFAField)) {
            return;
        }

        // Send the login form. wpForo's handler needs its button in the request, which form.submit() leaves out, and
        // the button also runs wpForo's own submit handlers (its reCAPTCHA adds its token there).
        function submitLoginForm() {
            if (wpforoForm) {
                submitBtn.disabled = false;
                submitBtn.click();
                return;
            }
            form.submit();
        }

        // wpForo only: when the check can't run (blocked, offline, an old page), leave the sign-in to wpForo as it
        // works without this script. The code is still required on the server for the roles that need one.
        function wpforoCheckFailed() {
            codeSent = true;
            requiresCode = false;
            setLoading(false);
            statusEl.style.display = 'none';
            submitLoginForm();
        }

        function setButtonText(text) {
            if (isWooCommerce) {
                submitBtn.textContent = text;
            } else {
                submitBtn.value = text;
            }
        }

        function setLoading(isLoading) {
            if (isLoading) {
                submitBtn.disabled = true;
                setButtonText((i18n.checking || 'Checking...') + ' \u23F3');
                submitBtn.style.opacity = '0.7';
            } else {
                submitBtn.disabled = false;
                setButtonText(originalBtnText);
                submitBtn.style.opacity = '1';
            }
        }

        form.addEventListener('submit', function(e) {
            if (requiresCode && !codeField.value.trim()) {
                e.preventDefault();
                if (wpforoForm) {
                    e.stopImmediatePropagation();
                }
                statusEl.style.color = 'red';
                statusEl.textContent = i18n.enterCode || 'Please enter the verification code';
                statusEl.style.display = 'block';
                return false;
            }

            if (!codeSent && userField.value.trim() && passField.value.trim()) {
                e.preventDefault();
                if (wpforoForm) {
                    // wpForo's reCAPTCHA must wait until we know whether a code is needed.
                    e.stopImmediatePropagation();
                }

                setLoading(true);
                statusEl.style.color = 'blue';
                statusEl.textContent = i18n.verifying || 'Verifying credentials...';
                statusEl.style.display = 'block';

                currentXhr = new XMLHttpRequest();
                currentXhr.open('POST', i18n.ajaxUrl, true);
                currentXhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                currentXhr.timeout = 25000;

                currentXhr.ontimeout = function() {
                    if (wpforoForm) {
                        wpforoCheckFailed();
                        return;
                    }
                    setLoading(false);
                    codeSent = false;
                    requiresCode = false;
                    statusEl.style.color = 'red';
                    statusEl.textContent = i18n.timeout || 'Request timeout. Please try again.';
                };

                currentXhr.onerror = function() {
                    if (wpforoForm) {
                        wpforoCheckFailed();
                        return;
                    }
                    setLoading(false);
                    codeSent = false;
                    requiresCode = false;
                    statusEl.style.color = 'red';
                    statusEl.textContent = i18n.connectionError || 'Connection error. Please try again.';
                };

                currentXhr.onload = function() {
                    if (wpforoForm) {
                        var usable = false;
                        if (currentXhr.status === 200) {
                            try {
                                usable = !!JSON.parse(currentXhr.responseText);
                            } catch (err) {
                                usable = false;
                            }
                        }
                        if (!usable) {
                            wpforoCheckFailed();
                            return;
                        }
                    }
                    if (currentXhr.status === 200) {
                        var res = JSON.parse(currentXhr.responseText);
                        if (res.success) {
                            if (res.data.requires_2fa) {
                                codeSent = true;
                                requiresCode = true;
                                setLoading(false);
                                if (res.data.prefix) {
                                    var wrapper = document.getElementById('smstunnel-2fa-input-wrapper');
                                    var prefixSpan = document.createElement('span');
                                    prefixSpan.id = 'smstunnel-prefix-display';
                                    prefixSpan.style.cssText = 'display:inline-flex; align-items:center; font-size:16px; font-weight:bold; padding:0 10px; background:#f0f0f1; border:1px solid #8c8f94; border-right:none; border-radius:4px 0 0 4px; white-space:nowrap;';
                                    prefixSpan.textContent = res.data.prefix + ' -';
                                    wrapper.insertBefore(prefixSpan, codeField);
                                    codeField.style.cssText = 'flex:1; min-width:100px; border-radius:0 4px 4px 0; margin:0;';
                                }
                                twoFAField.style.display = 'block';
                                if (rememberDeviceField) {
                                    rememberDeviceField.style.display = 'block';
                                }
                                codeField.focus();
                                statusEl.style.color = 'green';
                                statusEl.textContent = res.data.message;
                                statusEl.style.display = 'block';
                            } else if (res.data.bypass) {
                                setButtonText(i18n.loggingIn || 'Logging in...');
                                statusEl.style.color = 'orange';
                                statusEl.textContent = res.data.message || (i18n.serverUnavailable || 'SMS server unavailable - logging in without 2FA');
                                statusEl.style.display = 'block';
                                codeSent = true;
                                setTimeout(function() { submitLoginForm(); }, 500);
                            } else if (res.data.requires_phone_setup) {
                                // Phone setup required
                                setupToken = res.data.setup_token;
                                setupNonce = res.data.setup_nonce;
                                setLoading(false);
                                phoneSetupEl.style.display = 'block';
                                phoneSetupMsg.textContent = res.data.message;
                                submitBtn.style.display = 'none';
                                statusEl.style.display = 'none';
                                phoneInput.focus();
                            } else {
                                codeSent = true;
                                submitLoginForm();
                            }
                        } else {
                            setLoading(false);
                            codeSent = false;
                            requiresCode = false;
                            twoFAField.style.display = 'none';
                            statusEl.style.color = 'red';
                            statusEl.textContent = res.data ? res.data.message : 'Error';
                            statusEl.style.display = 'block';
                        }
                    } else {
                        setLoading(false);
                        codeSent = false;
                        requiresCode = false;
                        twoFAField.style.display = 'none';
                        statusEl.style.color = 'red';
                        statusEl.textContent = i18n.serverError || 'Server error. Please try again.';
                        statusEl.style.display = 'block';
                    }
                };
                var nonceField = document.getElementById('smstunnel_2fa_nonce');
                var nonceValue = nonceField ? nonceField.value : '';
                currentXhr.send('action=smstunnel_wp_send_2fa&nonce=' + encodeURIComponent(nonceValue) + '&username=' + encodeURIComponent(userField.value) + '&password=' + encodeURIComponent(passField.value));
            }
        }, !!wpforoForm);

        // Handler for "Send Verification Code" button
        if (sendPhoneCodeBtn) {
            sendPhoneCodeBtn.addEventListener('click', function() {
                var phone = phoneInput.value.trim();
                if (!phone) {
                    phoneSetupMsg.style.color = '#dc3232';
                    phoneSetupMsg.textContent = i18n.enterPhone || 'Please enter your phone number.';
                    return;
                }

                var btn = this;
                btn.disabled = true;
                btn.textContent = i18n.sending || 'Sending...';

                var xhr = new XMLHttpRequest();
                xhr.open('POST', i18n.ajaxUrl);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                xhr.onreadystatechange = function() {
                    if (xhr.readyState === 4) {
                        btn.disabled = false;
                        btn.textContent = i18n.sendCode || 'Send Verification Code';
                        try {
                            var resp = JSON.parse(xhr.responseText);
                            if (resp.success) {
                                phoneInputGroup.style.display = 'none';
                                phoneCodeGroup.style.display = 'block';
                                phoneSetupMsg.style.color = '#46b450';
                                phoneSetupMsg.textContent = resp.data.message;
                                phoneCodeInput.focus();
                            } else {
                                phoneSetupMsg.style.color = '#dc3232';
                                phoneSetupMsg.textContent = resp.data.message;
                            }
                        } catch (e) {
                            phoneSetupMsg.style.color = '#dc3232';
                            phoneSetupMsg.textContent = i18n.serverError || 'Server error. Please try again.';
                        }
                    }
                };
                xhr.send('action=smstunnel_verify_phone_setup&setup_token=' + encodeURIComponent(setupToken) + '&setup_nonce=' + encodeURIComponent(setupNonce) + '&phone=' + encodeURIComponent(phone));
            });
        }

        // Handler for "Verify Code" button
        if (verifyPhoneCodeBtn) {
            verifyPhoneCodeBtn.addEventListener('click', function() {
                var code = phoneCodeInput.value.trim();
                if (!code) {
                    phoneSetupMsg.style.color = '#dc3232';
                    phoneSetupMsg.textContent = i18n.enterVerificationCode || 'Please enter the verification code.';
                    return;
                }

                var btn = this;
                btn.disabled = true;
                btn.textContent = i18n.verifyingCode || 'Verifying...';

                var xhr = new XMLHttpRequest();
                xhr.open('POST', i18n.ajaxUrl);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                xhr.onreadystatechange = function() {
                    if (xhr.readyState === 4) {
                        btn.disabled = false;
                        btn.textContent = i18n.verifyCode || 'Verify Code';
                        try {
                            var resp = JSON.parse(xhr.responseText);
                            if (resp.success && resp.data.phone_saved) {
                                phoneSetupMsg.style.color = '#46b450';
                                phoneSetupMsg.textContent = resp.data.message;
                                // Submit login form after short delay
                                setTimeout(function() {
                                    codeSent = true;
                                    submitLoginForm();
                                }, 1000);
                            } else {
                                phoneSetupMsg.style.color = '#dc3232';
                                phoneSetupMsg.textContent = resp.data.message;
                            }
                        } catch (e) {
                            phoneSetupMsg.style.color = '#dc3232';
                            phoneSetupMsg.textContent = i18n.serverError || 'Server error. Please try again.';
                        }
                    }
                };
                xhr.send('action=smstunnel_confirm_phone_setup&setup_token=' + encodeURIComponent(setupToken) + '&setup_nonce=' + encodeURIComponent(setupNonce) + '&code=' + encodeURIComponent(code));
            });
        }

        // Handler for "Skip" button
        if (skipPhoneSetupBtn) {
            skipPhoneSetupBtn.addEventListener('click', function() {
                var btn = this;
                btn.disabled = true;
                btn.textContent = i18n.skipping || 'Skipping...';

                var xhr = new XMLHttpRequest();
                xhr.open('POST', i18n.ajaxUrl);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                xhr.onreadystatechange = function() {
                    if (xhr.readyState === 4) {
                        btn.disabled = false;
                        btn.textContent = i18n.skipPhone || 'Skip - I do not have my phone';
                        try {
                            var resp = JSON.parse(xhr.responseText);
                            if (resp.success && resp.data.skipped) {
                                phoneSetupMsg.style.color = '#46b450';
                                phoneSetupMsg.textContent = resp.data.message;
                                // Submit login form after short delay
                                setTimeout(function() {
                                    codeSent = true;
                                    submitLoginForm();
                                }, 1000);
                            } else {
                                phoneSetupMsg.style.color = '#dc3232';
                                phoneSetupMsg.textContent = (resp.data ? resp.data.message : (i18n.error || 'Error. Please try again.'));
                            }
                        } catch (e) {
                            phoneSetupMsg.style.color = '#dc3232';
                            phoneSetupMsg.textContent = i18n.serverError || 'Server error. Please try again.';
                        }
                    }
                };
                xhr.send('action=smstunnel_skip_phone_setup&setup_token=' + encodeURIComponent(setupToken) + '&setup_nonce=' + encodeURIComponent(setupNonce));
            });
        }
    });
})();
