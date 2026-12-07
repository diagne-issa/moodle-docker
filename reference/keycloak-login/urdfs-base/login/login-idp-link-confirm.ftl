<#-- login-idp-link-confirm.ftl -->

<#import "urdfs-layout.ftl" as urdfsLayout>

<@urdfsLayout.pageStart title=msg("linkAccountPageTitle") pageClass="login-page" />


      <div class="login-content">
        <section class="login-left">
          <form class="login-form" id="kc-idp-link-confirm-form" action="${url.loginAction}" method="post">
            <div class="login-form-header">
              <div class="login-icon">
                <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                  <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                  <circle cx="9" cy="7" r="4"></circle>
                  <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                  <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                </svg>
              </div>
              <div>
                <h1>${msg("linkAccountHeading")}</h1>
                <p>${msg("linkAccountSubtitle")}</p>
              </div>
            </div>

            <#if message?has_content>
              <div class="login-error" role="alert">
                <span>!</span>
                <p>${message.summary}</p>
              </div>
            </#if>

            <p class="login-description">
              ${msg("linkAccountInstructionsNoPassword")}
            </p>

            <!-- Boutons avec les valeurs attendues par Keycloak -->
            <div class="form-group" style="display: flex; flex-direction: column; gap: 10px; margin-top: 20px;">
              <button
                class="login-submit"
                name="submitAction"
                type="submit"
                value="linkAccount"
              >
                ${msg("linkAccountContinue")}
              </button>
              <button
                class="login-submit login-submit-alternative"
                name="submitAction"
                type="submit"
                value="updateProfile"
                formnovalidate
              >
                ${msg("linkAccountReview")}
              </button>
            </div>

            <input type="hidden" name="existingAccount" value="${existingAccount!''}" />
          </form>

          <@urdfsLayout.support />
        </section>

        <section class="sso-info">
          <div class="sso-info-header">
            <div>
              <span>${msg("linkAccountFeatureLabel")}</span>
              <h2>${msg("linkAccountFeatureHeadingLineOne")}<br>${msg("linkAccountFeatureHeadingLineTwo")}</h2>
            </div>
          </div>
          <p class="sso-description">
            ${msg("linkAccountFeatureIntroduction")}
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
