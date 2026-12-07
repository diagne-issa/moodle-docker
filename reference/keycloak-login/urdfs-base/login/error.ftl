<#-- error.ftl -->

<#import "urdfs-layout.ftl" as urdfsLayout>

<@urdfsLayout.pageStart title=msg("errorPageTitle") pageClass="login-page" />

<div class="login-content">
    <section class="login-left">
        <div class="login-form">
            <div class="login-form-header">
                <div class="login-icon" style="background: var(--danger-light); color: var(--danger);">
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="8" x2="12" y2="12"></line>
                        <line x1="12" y1="16" x2="12.01" y2="16"></line>
                    </svg>
                </div>
                <div>
                    <h1>${msg("errorHeading")}</h1>
                    <p>${msg("errorSubtitle")}</p>
                </div>
            </div>

            <#if message?has_content>
                <div class="login-error" role="alert">
                    <span>!</span>
                    <p>${message.summary}</p>
                </div>
            </#if>

            <p class="login-description">
                ${msg("errorInstructions")}
            </p>

            <div class="form-group" style="display: flex; flex-direction: column; gap: 10px; margin-top: 20px;">
                <#if realm.attributes.urdfsLoginUrl?? && realm.attributes.urdfsLoginUrl?has_content>
                    <a href="${realm.attributes.urdfsLoginUrl}" class="login-submit" style="text-decoration: none; display: flex; align-items: center; justify-content: center; gap: 8px;">
                        <svg class="login-submit-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                            <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2-2h-4"></path>
                            <path d="m10 17 5-5-5-5"></path>
                            <path d="M15 12H3"></path>
                        </svg>
                        <span>${msg("backToLogin")}</span>
                    </a>
                </#if>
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
        <p class="sso-description">
            ${msg("errorFeatureIntroduction")}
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
                    <strong>${msg("errorFeatureSecurityTitle")}</strong>
                    <span>${msg("errorFeatureSecurityDescription")}</span>
                </div>
            </div>
        </div>
    </section>
</div>

<@urdfsLayout.pageEnd />
