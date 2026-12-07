<#-- login-recovery-authn-code-config.ftl -->

<#import "urdfs-layout.ftl" as urdfsLayout>

<#assign urdfsPageTrailingContent>
<script>
        document.addEventListener("DOMContentLoaded", function () {
          const button = document.getElementById("downloadRecoveryCodes");
          const list = document.querySelector(".recovery-codes-list");

          if (!button) {
            console.error("Bouton downloadRecoveryCodes introuvable.");
            return;
          }

          button.addEventListener("click", function () {
            const codesList = document.querySelector(".recovery-codes-list");

            if (!codesList || codesList.querySelectorAll("li").length === 0) {
              console.error("Aucun code de récupération trouvé.");
              alert("Impossible de trouver les codes de récupération.");
              return;
            }

            const codes = Array.from(codesList.querySelectorAll("li"))
              .map(function (item, index) {
                return (index + 1) + ": " + item.textContent.trim();
              })
              .join("\r\n");

            const blob = new Blob(
              ["URDFS - Codes de récupération\r\n\r\n" + codes + "\r\n"],
              { type: "text/plain;charset=utf-8" }
            );

            const url = URL.createObjectURL(blob);
            const link = document.createElement("a");

            link.href = url;
            link.download = "urdfs-codes-recuperation.txt";
            link.style.display = "none";

            document.body.appendChild(link);
            link.click();
            link.remove();

            setTimeout(function () {
              URL.revokeObjectURL(url);
            }, 1000);
          });
        });
    </script>
</#assign>

<@urdfsLayout.pageStart title=msg("recoveryPageTitle") pageClass="login-page" showLocale=true />


            <div class="login-content">
                <section class="login-left">
                    <form class="login-form" id="kc-recovery-config-form" action="${url.loginAction}" method="post">
                        <input
                            type="hidden"
                            name="generatedRecoveryAuthnCodes"
                            value="${recoveryAuthnCodesConfigBean.generatedRecoveryAuthnCodesAsString}"
                        />

                        <input
                            type="hidden"
                            name="generatedAt"
                            value="${recoveryAuthnCodesConfigBean.generatedAt?c}"
                        />

                        <input
                            type="hidden"
                            name="userLabel"
                            value="${msg('recovery-codes-label-default')}"
                        />
                        <div class="login-form-header">
                            <div class="login-icon">
                                <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                                    <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                                    <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                                    <path d="m14 17 2 2 4-4"></path>
                                </svg>
                            </div>
                            <div>
                                <h1>${msg("recoveryHeading")}</h1>
                                <p>${msg("recoverySubtitle")}</p>
                            </div>
                        </div>

                        <#if message?has_content>
                            <div class="login-error" role="alert">
                                <span>!</span>
                                <p>${message.summary}</p>
                            </div>
                        </#if>

                        <p class="login-description" style="margin-bottom: 15px;">
                            ${msg("recoveryInstructions")}
                        </p>

                        <div class="recovery-codes-container">
                            <ol id="recovery-codes-list" class="recovery-codes-list">
                                <#list recoveryAuthnCodesConfigBean.generatedRecoveryAuthnCodesList as code>
                                    <li>${code}</li>
                                </#list>
                            </ol>
                        </div>

                        <div class="recovery-download-container">
                            <button
                                type="button"
                                id="downloadRecoveryCodes"
                                class="recovery-download-btn"
                            >
                                <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                    <polyline points="7 10 12 15 17 10"></polyline>
                                    <line x1="12" y1="15" x2="12" y2="3"></line>
                                </svg>
                                ${msg("recoveryDownload")}
                            </button>
                        </div>

                        <div class="form-group" style="margin-top: 25px;">
                            <label class="remember-me" style="font-size: 11px; align-items: flex-start;">
                                <input type="checkbox" id="kc-recovery-saved" name="kc-recovery-saved" required style="margin-top: 2px;">
                                <span>${msg("recoveryAcknowledge")}</span>
                            </label>
                        </div>

                        <button
                            class="login-submit"
                            id="kc-recovery-config"
                            name="login"
                            type="submit"
                        >
                            <svg class="login-submit-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                                <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path>
                                <path d="m10 17 5-5-5-5"></path>
                                <path d="M15 12H3"></path>
                            </svg>
                            <span>${msg("recoverySubmit")}</span>
                        </button>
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
                        </div>
                    </div>
                </section>
            </div>


<@urdfsLayout.pageEnd trailingContent=urdfsPageTrailingContent />
