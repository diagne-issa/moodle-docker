<#import "urdfs-layout.ftl" as urdfsLayout>
<#import "user-profile-commons.ftl" as userProfileCommons>
<#import "register-commons.ftl" as registerCommons>

<@urdfsLayout.pageStart title=msg("registrationPageTitle") pageClass="login-page" showLocale=true />

      <div class="login-content">
        <section class="login-left">
          <form class="login-form" id="kc-register-form" action="${url.registrationAction}" method="post">
            <div class="login-form-header">
              <div class="login-icon">
                <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                  <path d="M20 21a8 8 0 0 0-16 0"></path>
                  <circle cx="12" cy="8" r="5"></circle>
                  <path d="M19 8v6"></path>
                  <path d="M16 11h6"></path>
                </svg>
              </div>
              <div>
                <h1>${msg("registrationHeading")}</h1>
                <p>${msg("registrationSubtitle")}</p>
              </div>
            </div>

            <#if message?has_content>
              <div class="login-error" role="alert">
                <span>!</span>
                <p>${message.summary}</p>
              </div>
            </#if>

            <p class="login-description">${msg("registrationInstructions")}</p>

            <#list profile.attributes as attribute>
              <#if attribute.name == "locale" && realm.internationalizationEnabled && locale.currentLanguageTag?has_content>
                <input type="hidden" id="${attribute.name}" name="${attribute.name}" value="${locale.currentLanguageTag}">
              <#else>
                <div class="form-group">
                  <label for="${attribute.name}">
                    ${advancedMsg(attribute.displayName!'')}
                    <#if attribute.required><span class="kc-required">*</span></#if>
                  </label>
                  <div class="input-wrapper">
                    <svg class="input-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                      <#if attribute.name == "email">
                        <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                        <polyline points="22,6 12,13 2,6"></polyline>
                      <#elseif attribute.name == "username">
                        <path d="M20 21a8 8 0 0 0-16 0"></path>
                        <circle cx="12" cy="8" r="5"></circle>
                      <#else>
                        <path d="M20 21a8 8 0 0 0-16 0"></path>
                        <circle cx="12" cy="8" r="5"></circle>
                      </#if>
                    </svg>
                    <@userProfileCommons.inputFieldByType attribute=attribute />
                  </div>
                  <#if messagesPerField.existsError('${attribute.name}')>
                    <p class="login-field-error">${kcSanitize(messagesPerField.get('${attribute.name}'))?no_esc}</p>
                  </#if>
                </div>

                <#if passwordRequired?? && passwordRequired && (attribute.name == "username" || (attribute.name == "email" && realm.registrationEmailAsUsername))>
                  <div class="form-group">
                    <label for="password">${msg("password")} <span class="kc-required">*</span></label>
                    <div class="input-wrapper">
                      <svg class="input-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                        <circle cx="12" cy="16" r="1"></circle>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                      </svg>
                      <input id="password" name="password" type="password" autocomplete="new-password" placeholder="${msg("passwordPlaceholder")}" required aria-invalid="<#if messagesPerField.existsError('password','password-confirm')>true</#if>">
                      <button class="password-toggle" type="button" data-password-toggle="password" aria-label="${msg("showPassword")}" aria-controls="password" aria-pressed="false" data-show-label="${msg("showPassword")}" data-hide-label="${msg("hidePassword")}">
                        <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                          <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"></path>
                          <circle cx="12" cy="12" r="3"></circle>
                        </svg>
                      </button>
                    </div>
                    <#if messagesPerField.existsError('password')>
                      <p class="login-field-error">${kcSanitize(messagesPerField.get('password'))?no_esc}</p>
                    </#if>
                  </div>

                  <div class="form-group">
                    <label for="password-confirm">${msg("passwordConfirm")} <span class="kc-required">*</span></label>
                    <div class="input-wrapper">
                      <svg class="input-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                        <circle cx="12" cy="16" r="1"></circle>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                      </svg>
                      <input id="password-confirm" name="password-confirm" type="password" autocomplete="new-password" placeholder="${msg("passwordConfirmPlaceholder")}" required aria-invalid="<#if messagesPerField.existsError('password-confirm')>true</#if>">
                      <button class="password-toggle" type="button" data-password-toggle="password-confirm" aria-label="${msg("showPassword")}" aria-controls="password-confirm" aria-pressed="false" data-show-label="${msg("showPassword")}" data-hide-label="${msg("hidePassword")}">
                        <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                          <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"></path>
                          <circle cx="12" cy="12" r="3"></circle>
                        </svg>
                      </button>
                    </div>
                    <#if messagesPerField.existsError('password-confirm')>
                      <p class="login-field-error">${kcSanitize(messagesPerField.get('password-confirm'))?no_esc}</p>
                    </#if>
                  </div>
                </#if>
              </#if>
            </#list>

            <@registerCommons.termsAcceptance />

            <#if recaptchaRequired?? && (recaptchaVisible!false)>
              <div class="form-group">
                <div class="g-recaptcha" data-size="compact" data-sitekey="${recaptchaSiteKey}" data-action="${recaptchaAction}"></div>
              </div>
            </#if>

            <#if recaptchaRequired?? && !(recaptchaVisible!false)>
              <script>
                function onSubmitRecaptcha(token) {
                  document.getElementById("kc-register-form").requestSubmit();
                }
              </script>
              <button class="login-submit g-recaptcha" id="kc-register" type="submit" data-sitekey="${recaptchaSiteKey}" data-callback="onSubmitRecaptcha" data-action="${recaptchaAction}" data-loading-text="${msg("registrationInProgress")}">
            <#else>
              <button class="login-submit" id="kc-register" type="submit" data-loading-text="${msg("registrationInProgress")}">
            </#if>
              <svg class="login-submit-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path>
                <path d="m10 17 5-5-5-5"></path>
                <path d="M15 12H3"></path>
              </svg>
              <span>${msg("registrationSubmit")}</span>
              <span class="login-spinner" aria-hidden="true" hidden></span>
            </button>

            <#if social.providers?? && (!client?? || (client.attributes["urdfs.hide.registration.link"]!"false") != "true")>
              <#list social.providers as provider>
                <#if provider.alias == "google-public">
                  <div class="social-login-separator">
                    <span>${msg("orLoginWith")}</span>
                  </div>
                  <div class="social-providers">
                    <@urdfsLayout.googleButton provider=provider buttonId="register-google-public" label=msg("registerWithGoogle") />
                  </div>
                </#if>
              </#list>
            </#if>

            <div class="registration-link">
              <span>${msg("registrationExistingAccount")}</span>
              <a href="${url.loginUrl}">${msg("loginButton")}</a>
            </div>
          </form>

          <@urdfsLayout.support />
        </section>

        <section class="sso-info">
          <div class="sso-info-header">
            <div>
              <span>${msg("registrationFeatureLabel")}</span>
              <h2>${msg("registrationFeatureHeadingLineOne")}<br>${msg("registrationFeatureHeadingLineTwo")}</h2>
            </div>
          </div>
          <p class="sso-description">${msg("registrationFeatureIntroduction")}</p>
          <div class="sso-features">
            <div class="sso-feature">
              <div class="sso-feature-icon" aria-hidden="true">
                <svg focusable="false" viewBox="0 0 24 24">
                  <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                  <polyline points="22,6 12,13 2,6"></polyline>
                </svg>
              </div>
              <div>
                <strong>${msg("registrationFeatureEmailTitle")}</strong>
                <span>${msg("registrationFeatureEmailDescription")}</span>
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
                <strong>${msg("registrationFeatureAccessTitle")}</strong>
                <span>${msg("registrationFeatureAccessDescription")}</span>
              </div>
            </div>
          </div>
        </section>
      </div>

<#assign registrationTrailingContent>
  <script src="${url.resourcesPath}/js/register.js" defer></script>
  <#list profile.html5DataAnnotations?keys as key>
    <script type="module" src="${url.resourcesPath}/js/${key}.js"></script>
  </#list>
</#assign>
<@urdfsLayout.pageEnd trailingContent=registrationTrailingContent />
