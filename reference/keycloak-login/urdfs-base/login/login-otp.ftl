<#-- login-otp.ftl -->

<#import "urdfs-layout.ftl" as urdfsLayout>

<@urdfsLayout.pageStart title=msg("otpPageTitle") pageClass="login-page" showLocale=true />

<div class="login-content">
    <section class="login-left">
        <form class="login-form" id="kc-otp-login-form" action="${url.loginAction}" method="post">
            <div class="login-form-header">
                <div class="login-icon">
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                        <circle cx="12" cy="16" r="1"></circle>
                    </svg>
                </div>
                <div>
                    <h1>${msg("otpHeading")}</h1>
                    <p>${msg("otpSubtitle")}</p>
                </div>
            </div>

            <#if message?has_content>
                <div class="login-error" role="alert">
                    <span>!</span>
                    <p>${message.summary}</p>
                </div>
            </#if>

            <div class="form-group">
                <label for="otp">${msg("otpLabel")}</label>
                <div class="input-wrapper">
                    <svg class="input-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                        <circle cx="12" cy="16" r="1"></circle>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                    </svg>
                    <input
                        id="otp"
                        name="otp"
                        type="text"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        placeholder="${msg("otpPlaceholder")}"
                        autofocus
                        required
                    >
                </div>
                <#if messagesPerField.existsError('otp')>
                    <p class="login-field-error">${messagesPerField.get('otp')}</p>
                </#if>
            </div>

            <button
                class="login-submit"
                id="kc-otp-login"
                name="login"
                type="submit"
            >
                <svg class="login-submit-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                    <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path>
                    <path d="m10 17 5-5-5-5"></path>
                    <path d="M15 12H3"></path>
                </svg>
                <span>${msg("otpSubmit")}</span>
            </button>

            <#if auth?has_content && auth.showTryAnotherWayLink()>
                <div class="login-help" style="margin-top: 15px;">
                    <input name="tryAnotherWay" type="hidden" value="on" id="kc-try-another-way-input" disabled>
                    <button
                        type="submit"
                        class="forgot-password"
                        style="background: none; border: none; padding: 0; cursor: pointer;"
                        onclick="document.getElementById('kc-try-another-way-input').disabled = false; document.getElementById('otp').removeAttribute('required');"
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
                <h2>${msg("otpFeatureHeadingLineOne")}<br>${msg("otpFeatureHeadingLineTwo")}</h2>
            </div>
        </div>
        <p class="sso-description">
            ${msg("otpFeatureIntroduction")}
        </p>
        <div class="sso-features">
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
        </div>
    </section>
</div>

<@urdfsLayout.pageEnd />
