<#import "urdfs-layout.ftl" as urdfsLayout>

<@urdfsLayout.pageStart title=msg("expiredPageTitle") pageClass="login-page" showLocale=true />

<div class="login-content">
    <section class="login-left">
        <div class="login-form">
            <div class="login-form-header">
                <div class="login-icon" style="background: var(--warning-light); color: var(--warning);">
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="9"></circle>
                        <path d="M12 7v5l3 2"></path>
                    </svg>
                </div>
                <div>
                    <h1>${msg("expiredHeading")}</h1>
                    <p>${msg("expiredSubtitle")}</p>
                </div>
            </div>

            <p class="login-description">${msg("expiredDescription")}</p>

            <div class="expired-actions">
                <a class="info-action" id="loginRestartLink" href="${url.loginRestartFlowUrl}">
                    <span>${msg("expiredRestart")}</span>
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <path d="M3 12a9 9 0 1 0 2.64-6.36"></path>
                        <path d="M3 4v5h5"></path>
                    </svg>
                </a>
                <a class="info-action expired-continue" id="loginContinueLink" href="${url.loginAction}">
                    <span>${msg("expiredContinue")}</span>
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <path d="M5 12h14"></path>
                        <path d="m12 5 7 7-7 7"></path>
                    </svg>
                </a>
            </div>

        </div>

        <@urdfsLayout.support />
    </section>

    <section class="sso-info">
        <div class="sso-info-header">
            <div>
                <span>${msg("errorFeatureLabel")}</span>
                <h2>${msg("errorFeatureHeadingLineOne")}<br>${msg("errorFeatureHeadingLineTwo")}</h2>
            </div>
        </div>
        <p class="sso-description">${msg("errorFeatureIntroduction")}</p>
        <div class="sso-features">
            <div class="sso-feature">
                <div class="sso-feature-icon" aria-hidden="true">
                    <svg focusable="false" viewBox="0 0 24 24">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                        <path d="m9 12 2 2 4-4"></path>
                    </svg>
                </div>
                <div>
                    <strong>${msg("errorFeatureSecurityTitle")}</strong>
                    <span>${msg("errorFeatureSecurityDescription")}</span>
                </div>
                <svg class="sso-check" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                    <path d="m20 6-11 11-5-5"></path>
                </svg>
            </div>
        </div>
    </section>
</div>

<@urdfsLayout.pageEnd />
