<#import "urdfs-layout.ftl" as urdfsLayout>

<@urdfsLayout.pageStart title=msg("emailOtpPageTitle") pageClass="login-page" showLocale=true />

<div class="login-content">
    <section class="login-left">
        <form class="login-form" id="kc-otp-login-form" action="${url.loginAction}" method="post">
            <div class="login-form-header">
                <div class="login-icon">
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <rect x="3" y="5" width="18" height="14" rx="2"></rect>
                        <path d="m3 7 9 6 9-6"></path>
                    </svg>
                </div>
                <div>
                    <h1>${msg("emailOtpHeading")}</h1>
                    <p>${msg("emailOtpSubtitle")}</p>
                </div>
            </div>

            <#if message?has_content>
                <div class="login-error" role="alert">
                    <span>!</span>
                    <p>${message.summary}</p>
                </div>
            </#if>

            <#if (maskedEmail!'')?has_content>
                <p class="email-otp-recipient">${msg("emailOtpRecipient", maskedEmail)}</p>
            </#if>

            <div class="form-group">
                <label for="email-otp">${msg("emailOtpLabel")}</label>
                <div class="input-wrapper">
                    <svg class="input-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                        <circle cx="12" cy="16" r="1"></circle>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                    </svg>
                    <input
                        id="email-otp"
                        name="email-otp"
                        type="text"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        aria-invalid="<#if messagesPerField.existsError('email-otp')>true<#else>false</#if>"
                        autofocus
                    >
                </div>
                <#if messagesPerField.existsError('email-otp')>
                    <p class="login-field-error" aria-live="polite">${messagesPerField.get('email-otp')}</p>
                </#if>
            </div>

            <#if deviceTrustEnabled?? && deviceTrustEnabled>
                <label class="remember-me" for="trust-device">
                    <input type="checkbox" id="trust-device" name="trust-device" value="true">
                    <span>
                        <#if deviceTrustPermanent?? && deviceTrustPermanent>
                            ${msg("dontAskForCodePermanently")}
                        <#elseif trustDurationUnitKey??>
                            <#assign unitStr = msg(trustDurationUnitKey)>
                            <#if trustHideNumber?? && trustHideNumber>
                                ${msg("dontAskForCodeFor", "", unitStr)?trim}
                            <#else>
                                ${msg("dontAskForCodeFor", trustDurationValue!1, unitStr)}
                            </#if>
                        <#else>
                            ${msg("dontAskForCodePermanently")}
                        </#if>
                    </span>
                </label>
            </#if>

            <button class="login-submit" id="kc-login" name="login" type="submit">
                <svg class="login-submit-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                    <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path>
                    <path d="m10 17 5-5-5-5"></path>
                    <path d="M15 12H3"></path>
                </svg>
                <span>${msg("emailOtpSubmit")}</span>
            </button>

            <button class="login-secondary-submit" id="kc-resend-email" name="resend-email" type="submit">
                ${msg("emailOtpResend")}
            </button>

            <#if auth?has_content && auth.showTryAnotherWayLink()>
                <div class="login-help">
                    <input name="tryAnotherWay" type="hidden" value="on" id="kc-try-another-way-input" disabled>
                    <button
                        type="submit"
                        class="forgot-password"
                        onclick="document.getElementById('kc-try-another-way-input').disabled = false;"
                    >
                        ${msg("tryAnotherWay")}
                    </button>
                </div>
            </#if>

        </form>

        <@urdfsLayout.support />
        <div class="login-help">
            <a class="email-link-try-another-way" href="${url.loginRestartFlowUrl}">${msg("emailOtpRestartLogin")}</a>
        </div>
    </section>

    <section class="sso-info">
        <div class="sso-info-header">
            <div>
                <span>${msg("otpFeatureLabel")}</span>
                <h2>${msg("emailOtpFeatureHeadingLineOne")}<br>${msg("emailOtpFeatureHeadingLineTwo")}</h2>
            </div>
        </div>
        <p class="sso-description">${msg("emailOtpFeatureIntroduction")}</p>
        <div class="sso-features">
            <div class="sso-feature">
                <div class="sso-feature-icon" aria-hidden="true">
                    <svg focusable="false" viewBox="0 0 24 24">
                        <rect x="3" y="5" width="18" height="14" rx="2"></rect>
                        <path d="m3 7 9 6 9-6"></path>
                    </svg>
                </div>
                <div>
                    <strong>${msg("emailOtpFeatureCodeTitle")}</strong>
                    <span>${msg("emailOtpFeatureCodeDescription")}</span>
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
