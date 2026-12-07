<#import "urdfs-layout.ftl" as urdfsLayout>

<@urdfsLayout.pageStart title=msg("emailVerificationPageTitle") pageClass="login-page" showLocale=true />

<div class="login-content">
    <section class="login-left">
        <div class="login-form">
            <div class="login-form-header">
                <div class="login-icon verification-icon" aria-hidden="true">
                    <svg focusable="false" viewBox="0 0 24 24">
                        <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                        <polyline points="22,6 12,13 2,6"></polyline>
                        <path d="m9 16 2 2 4-4"></path>
                    </svg>
                </div>
                <div>
                    <h1>${msg("emailVerificationHeading")}</h1>
                    <p>${msg("emailVerificationSubtitle")}</p>
                </div>
            </div>

            <#if message?has_content>
                <div class="login-notice login-notice-warning" role="status">
                    <span aria-hidden="true">!</span>
                    <p>${kcSanitize(message.summary)?no_esc}</p>
                </div>
            </#if>

            <p class="login-description">
                <#if verifyEmail??>
                    ${msg("emailVerificationSentTo", verifyEmail)}
                <#else>
                    ${msg("emailVerificationSentTo", user.email)}
                </#if>
            </p>

            <#if isAppInitiatedAction??>
                <form id="kc-verify-email-form" class="email-verification-form" action="${url.loginAction}" method="post">
                    <#if verifyEmail??>
                        <button class="login-submit" type="submit">${msg("emailVerifyResend")}</button>
                    <#else>
                        <button class="login-submit" type="submit">${msg("emailVerifySend")}</button>
                    </#if>
                    <button class="login-secondary-submit" type="submit" name="cancel-aia" value="true" formnovalidate>
                        ${msg("doCancel")}
                    </button>
                </form>
            <#else>
                <p class="email-verification-resend">
                    ${msg("emailVerificationNotReceived")}
                    <a href="${url.loginAction}" data-urdfs-navigation>${msg("emailVerificationResendLink")}</a>
                </p>
            </#if>

        </div>

        <@urdfsLayout.support />
    </section>

    <section class="sso-info">
        <div class="sso-info-header">
            <div>
                <span>${msg("emailVerificationFeatureLabel")}</span>
                <h2>${msg("emailVerificationFeatureHeadingLineOne")}<br>${msg("emailVerificationFeatureHeadingLineTwo")}</h2>
            </div>
        </div>
        <p class="sso-description">${msg("emailVerificationFeatureIntroduction")}</p>
        <div class="sso-features">
            <div class="sso-feature">
                <div class="sso-feature-icon" aria-hidden="true">
                    <svg focusable="false" viewBox="0 0 24 24">
                        <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                        <polyline points="22,6 12,13 2,6"></polyline>
                    </svg>
                </div>
                <div>
                    <strong>${msg("emailVerificationFeatureEmailTitle")}</strong>
                    <span>${msg("emailVerificationFeatureEmailDescription")}</span>
                </div>
            </div>
            <div class="sso-feature">
                <div class="sso-feature-icon" aria-hidden="true">
                    <svg focusable="false" viewBox="0 0 24 24">
                        <path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.5 3.8 17 5 19 5a1 1 0 0 1 1 1z"></path>
                        <path d="m9 12 2 2 4-4"></path>
                    </svg>
                </div>
                <div>
                    <strong>${msg("emailVerificationFeatureSecurityTitle")}</strong>
                    <span>${msg("emailVerificationFeatureSecurityDescription")}</span>
                </div>
            </div>
        </div>
    </section>
</div>

<@urdfsLayout.pageEnd />
