"use strict";

const infoMessage = document.getElementById("kc-info-message");
const redirectUrl = infoMessage?.dataset.redirectUrl;
const configuredDelay = infoMessage?.dataset.redirectDelay;
const redirectDelay = configuredDelay === undefined ? 3000 : Number(configuredDelay);

if (redirectUrl && Number.isFinite(redirectDelay) && redirectDelay >= 0) {
  window.setTimeout(() => {
    window.location.replace(redirectUrl);
  }, redirectDelay);
}
