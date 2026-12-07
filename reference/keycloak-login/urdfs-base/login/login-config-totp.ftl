<#-- login-config-totp.ftl -->
<#import "password-commons.ftl" as passwordCommons>

<#import "urdfs-layout.ftl" as urdfsLayout>

<#assign urdfsPageHeadExtras>
    <style>
        .totp-step-title {
          font-size: 12px;
          font-weight: 700;
          color: var(--text);
          margin: 15px 0 8px;
          display: flex;
          align-items: center;
          gap: 8px;
        }
        .totp-step-number {
          display: inline-flex;
          align-items: center;
          justify-content: center;
          width: 20px;
          height: 20px;
          background: var(--primary-light);
          color: var(--primary);
          border-radius: 50%;
          font-size: 11px;
          flex-shrink: 0;
        }
        .totp-app-list {
          display: flex;
          flex-wrap: wrap;
          gap: 8px;
          margin-bottom: 15px;
        }
        .totp-app-link {
          display: inline-flex;
          align-items: center;
          gap: 6px;
          padding: 6px 10px;
          background: #f8fafc;
          border: 1px solid #e2e8f0;
          border-radius: 6px;
          font-size: 10px;
          font-weight: 600;
          color: var(--primary);
          text-decoration: none;
          transition: 0.2s ease;
        }
        .totp-app-link:hover {
          background: var(--white);
          border-color: var(--primary);
          box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
        .totp-app-link svg {
          width: 14px;
          height: 14px;
          fill: currentColor;
        }
        .totp-qr-container {
          display: flex;
          justify-content: center;
          margin: 10px 0 15px;
          padding: 10px;
          background: #f8fafc;
          border: 1px solid #e2e8f0;
          border-radius: 9px;
        }
        .totp-qr-container img {
          width: 140px;
          height: 140px;
        }
        .totp-manual-code {
          margin-top: 10px;
          font-family: monospace;
          font-size: 13px;
          text-align: center;
          letter-spacing: 1.5px;
          color: var(--primary);
          background: var(--primary-light);
          padding: 8px;
          border-radius: 6px;
          word-break: break-all;
        }
        .totp-instructions {
          font-size: 11px;
          color: #64748b;
          line-height: 1.5;
          margin-bottom: 10px;
        }
    </style>
</#assign>

<@urdfsLayout.pageStart title=msg("totpPageTitle") pageClass="login-page" headExtras=urdfsPageHeadExtras showLocale=true />

<div class="login-content">
    <section class="login-left">
        <form class="login-form" id="kc-totp-login-form" action="${url.loginAction}" method="post">
            <div class="login-form-header">
                <div class="login-icon">
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <rect x="5" y="2" width="14" height="20" rx="2" ry="2"></rect>
                        <path d="M12 18h.01"></path>
                    </svg>
                </div>
                <div>
                    <h1>${msg("totpHeading")}</h1>
                    <p>${msg("totpSubtitle")}</p>
                </div>
            </div>

            <#if message?has_content>
                <div class="login-error" role="alert">
                    <span>!</span>
                    <p>${message.summary}</p>
                </div>
            </#if>

            <!-- ÉTAPE 1 : Installation de l'application -->
            <div class="totp-step-title">
                <span class="totp-step-number">1</span>
                ${msg("totpStepInstall")}
            </div>
            <div class="totp-app-list">
                <!-- Google Authenticator -->
                <a href="https://play.google.com/store/apps/details?id=com.google.android.apps.authenticator2" target="_blank" rel="noopener" class="totp-app-link">
                    <svg viewBox="0 0 24 24"><path d="M3,20.5V3.5C3,2.91 3.34,2.39 3.84,2.15L13.69,12L3.84,21.85C3.34,21.6 3,21.09 3,20.5M16.81,15.12L6.05,21.34L14.54,12.85L16.81,15.12M20.16,10.81C20.5,11.08 20.75,11.5 20.75,12C20.75,12.5 20.53,12.9 20.18,13.18L17.89,14.5L15.39,12L17.89,9.5L20.16,10.81M6.05,2.66L16.81,8.88L14.54,11.15L6.05,2.66Z" /></svg>
                    Google Authenticator
                </a>
                <!-- Microsoft Authenticator -->
                <a href="https://apps.apple.com/app/microsoft-authenticator/id983156458" target="_blank" rel="noopener" class="totp-app-link">
                    <svg viewBox="0 0 24 24"><path d="M12,2A10,10 0 0,0 2,12A10,10 0 0,0 12,22A10,10 0 0,0 22,12A10,10 0 0,0 12,2M11,19.93C7.06,19.43 4,16.05 4,12C4,7.95 7.06,4.57 11,4.07V19.93M13,4.07C16.94,4.57 20,7.95 20,12C20,16.05 16.94,19.43 13,19.93V4.07Z" /></svg>
                    Microsoft Auth.
                </a>
                <!-- FreeOTP -->
                <a href="https://freeotp.github.io/" target="_blank" rel="noopener" class="totp-app-link">
                    <svg viewBox="0 0 24 24"><path d="M12,2A10,10 0 0,0 2,12A10,10 0 0,0 12,22A10,10 0 0,0 22,12A10,10 0 0,0 12,2M12,20A8,8 0 0,1 4,12A8,8 0 0,1 12,4A8,8 0 0,1 20,12A8,8 0 0,1 12,20M12,6A6,6 0 0,0 6,12A6,6 0 0,0 12,18A6,6 0 0,0 18,12A6,6 0 0,0 12,6M12,16A4,4 0 0,1 8,12A4,4 0 0,1 12,8A4,4 0 0,1 16,12A4,4 0 0,1 12,16Z" /></svg>
                    FreeOTP
                </a>
            </div>

            <!-- ÉTAPE 2 : Scan du QR Code -->
            <div class="totp-step-title">
                <span class="totp-step-number">2</span>
                ${msg("totpStepScan")}
            </div>

            <#if totp.totpSecretQrCode?? && totp.totpSecretQrCode?has_content>
                <div class="totp-qr-container">
                    <img src="data:image/png;base64,${totp.totpSecretQrCode}" alt="${msg('totpQrCodeAlt')}">
                </div>
            </#if>

            <p class="totp-instructions" style="text-align: center; margin-bottom: 5px;">${msg("totpManualInstructions")}</p>
            <div class="totp-manual-code">${totp.totpSecretEncoded!''}</div>

            <!-- ÉTAPE 3 : Validation -->
            <div class="totp-step-title" style="margin-top: 20px;">
                <span class="totp-step-number">3</span>
                ${msg("totpStepVerify")}
            </div>

            <div class="form-group">
                <label for="totp">${msg("totpLabel")}</label>
                <div class="input-wrapper">
                    <svg class="input-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                        <circle cx="12" cy="16" r="1"></circle>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                    </svg>
                    <input
                        id="totp"
                        name="totp"
                        type="text"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        placeholder="${msg("totpPlaceholder")}"
                        autofocus
                        required
                    >
                </div>
                <#if messagesPerField.existsError('totp')>
                    <p class="login-field-error">${messagesPerField.get('totp')}</p>
                </#if>
            </div>

            <div class="form-group">
                <label for="userLabel">${msg("totpDeviceLabel")}</label>
                <div class="input-wrapper">
                    <svg class="input-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                        <polyline points="22,6 12,13 2,6"></polyline>
                    </svg>
                    <input
                        id="userLabel"
                        name="userLabel"
                        type="text"
                        value="${(totp.userLabel!'')}"
                        placeholder="${msg("totpDevicePlaceholder")}"
                    >
                </div>
            </div>

            <div class="remember-me" style="margin-top: 15px; margin-bottom: 15px;">
                <@passwordCommons.logoutOtherSessions/>
            </div>

            <button
                class="login-submit"
                id="kc-totp-login"
                name="login"
                type="submit"
            >
                <svg class="login-submit-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                    <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path>
                    <path d="m10 17 5-5-5-5"></path>
                    <path d="M15 12H3"></path>
                </svg>
                <span>${msg("totpSubmit")}</span>
            </button>

            <input type="hidden" name="totpSecret" value="${totp.totpSecret!''}">
        </form>

        <@urdfsLayout.support />
    </section>

    <section class="sso-info">
        <div class="sso-info-header">
            <div>
                <span>${msg("otpFeatureLabel")}</span>
                <h2>${msg("totpFeatureHeadingLineOne")}<br>${msg("totpFeatureHeadingLineTwo")}</h2>
            </div>
        </div>
        <p class="sso-description">
            ${msg("totpFeatureIntroduction")}
        </p>
        <div class="sso-features">
            <div class="sso-feature">
                <div class="sso-feature-icon" aria-hidden="true">
                    <svg focusable="false" viewBox="0 0 24 24">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                        <path d="m9 12 2 2 4-4"></path>
                    </svg>
                </div>
                <div>
                    <strong>${msg("otpFeatureSecurityTitle")}</strong>
                    <span>${msg("otpFeatureSecurityDescription")}</span>
                </div>
                <svg class="sso-check" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                    <path d="m20 6-11 11-5-5"></path>
                </svg>
            </div>
            <div class="sso-feature">
                <div class="sso-feature-icon" aria-hidden="true">
                    <svg focusable="false" viewBox="0 0 24 24">
                        <rect x="5" y="2" width="14" height="20" rx="2" ry="2"></rect>
                        <path d="M12 18h.01"></path>
                    </svg>
                </div>
                <div>
                    <strong>${msg("otpFeatureAppTitle")}</strong>
                    <span>${msg("otpFeatureAppDescription")}</span>
                </div>
                <svg class="sso-check" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                    <path d="m20 6-11 11-5-5"></path>
                </svg>
            </div>
        </div>
    </section>
</div>

<@urdfsLayout.pageEnd />
