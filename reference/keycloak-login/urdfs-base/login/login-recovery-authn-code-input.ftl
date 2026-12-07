<#-- login-recovery-authn-code-input.ftl -->

<#import "urdfs-layout.ftl" as urdfsLayout>

<@urdfsLayout.pageStart title=msg("recoveryInputPageTitle") pageClass="login-page" showLocale=true />

<div class="login-content">
    <section class="login-left">
        <form class="login-form" id="kc-recovery-input-form" action="${url.loginAction}" method="post">
            <div class="login-form-header">
                <div class="login-icon">
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <rect x="5" y="2" width="14" height="20" rx="2" ry="2"></rect>
                        <path d="M12 18h.01"></path>
                        <path d="m9 12 2 2 4-4"></path>
                    </svg>
                </div>
                <div>
                    <h1>${msg("recoveryInputHeading")}</h1>
                    <p>${msg("recoveryInputSubtitle")}</p>
                </div>
            </div>

            <#if message?has_content>
                <div class="login-error" role="alert">
                    <span>!</span>
                    <p>${message.summary}</p>
                </div>
            </#if>

            <div class="form-group">
                <label for="authnCode">${msg("recoveryInputLabel")}</label>
                <div class="input-wrapper">
                    <svg class="input-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                    </svg>
                    <input id="recoveryCodeInput" name="recoveryCodeInput" type="text" autocomplete="off"
                        placeholder="${msg("recoveryInputPlaceholder")}"
                        autofocus
                        required>
                </div>
                <#if messagesPerField.existsError('authnCode')>
                    <p class="login-field-error">${messagesPerField.get('authnCode')}</p>
                </#if>
            </div>

            <button
                class="login-submit"
                id="kc-recovery-input"
                name="login"
                type="submit"
            >
                <svg class="login-submit-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                    <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path>
                    <path d="m10 17 5-5-5-5"></path>
                    <path d="M15 12H3"></path>
                </svg>
                <span>${msg("recoveryInputSubmit")}</span>
            </button>

            <#if auth?has_content && auth.showTryAnotherWayLink()>
                <div class="login-help" style="margin-top: 15px;">
                    <input type="hidden" name="tryAnotherWay" value="on" id="kc-try-another-way-input" disabled>
                    <button
                        type="submit"
                        class="forgot-password"
                        style="background: none; border: none; padding: 0; cursor: pointer;"
                        onclick="document.getElementById('kc-try-another-way-input').disabled = false; document.getElementById('recoveryCodeInput').removeAttribute('required');"
                    >
                        ${msg("tryAnotherWay")}
                    </button>
                </div>
            </#if>

        </form>

        <@urdfsLayout.support />
    </section>

    <section class="sso-info">
        <div class="sso-info-header">
            <div>
                <span>${msg("otpFeatureLabel")}</span>
                <h2>${msg("recoveryFeatureHeadingLineOne")}<br>${msg("recoveryFeatureHeadingLineTwo")}</h2>
            </div>
        </div>
        <p class="sso-description">
            ${msg("recoveryFeatureIntroduction")}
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
            </div>
        </div>
    </section>
</div>

<@urdfsLayout.pageEnd />
