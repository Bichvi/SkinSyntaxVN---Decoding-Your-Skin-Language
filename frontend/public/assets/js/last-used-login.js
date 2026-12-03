(function () {
  'use strict';

  var storageKey = 'skinsyntax:lastUsedLoginMethod';
  var supportedMethods = ['google', 'facebook', 'email'];
  var config = window.SkinSyntaxLastUsedLogin || {};
  var successfulMethod = config.successfulMethod;
  var lastUsedMethod = null;

  try {
    if (supportedMethods.indexOf(successfulMethod) !== -1) {
      window.localStorage.setItem(storageKey, successfulMethod);
    }

    var storedMethod = window.localStorage.getItem(storageKey);
    if (supportedMethods.indexOf(storedMethod) !== -1) {
      lastUsedMethod = storedMethod;
    }
  } catch (error) {
    lastUsedMethod = null;
  }

  document.querySelectorAll('[data-login-method]').forEach(function (option) {
    var badge = option.querySelector('[data-last-used-badge]');
    if (!badge) {
      return;
    }

    badge.hidden = option.getAttribute('data-login-method') !== lastUsedMethod;
  });
})();
