/**
 * KaiMail Admin Login page logic.
 */
class AdminAccessKeyStore {
    normalize(rawValue) {
        const raw = String(rawValue || "").trim();
        const envPrefix = "ADMIN_ACCESS_KEY=";

        if (raw.startsWith(envPrefix)) {
            return raw.slice(envPrefix.length).trim();
        }

        return raw;
    }
}

class AdminAuthApiClient {
    constructor(baseUrl, authEndpoint) {
        this.baseUrl = String(baseUrl || "").replace(/\/+$/, "");
        this.authEndpoint = this.normalizePath(authEndpoint || "/api/admin/auth.php");
    }

    normalizePath(path) {
        const raw = String(path || "").trim();
        if (raw === "") {
            return "/api/admin/auth.php";
        }
        if (/^https?:\/\//i.test(raw)) {
            return raw;
        }
        return raw.startsWith("/") ? raw : `/${raw}`;
    }

    buildUrl(path) {
        if (/^https?:\/\//i.test(path)) {
            return path;
        }
        return `${this.baseUrl}${path}`;
    }

    async verify() {
        try {
            const response = await fetch(this.buildUrl(this.authEndpoint), {
                method: "GET",
                credentials: "same-origin",
            });

            if (response.ok) {
                return { ok: true, status: response.status, message: "Xác thực thành công" };
            }

            const data = await this.readJsonSafe(response);
            return {
                ok: false,
                status: response.status,
                message: String(data?.message || data?.error || "Chưa xác thực"),
            };
        } catch (error) {
            return { ok: false, status: 0, message: "Không thể kết nối máy chủ" };
        }
    }

    async login(password) {
        if (!password) {
            return { ok: false, status: 0, message: "Vui lòng nhập khóa truy cập" };
        }

        try {
            const response = await fetch(this.buildUrl(this.authEndpoint), {
                method: "POST",
                credentials: "same-origin",
                headers: {
                    "Content-Type": "application/json",
                },
                body: JSON.stringify({ password }),
            });

            const data = await this.readJsonSafe(response);
            if (response.ok && data?.success) {
                return { ok: true, status: response.status, message: "Đăng nhập thành công" };
            }

            return {
                ok: false,
                status: response.status,
                message: String(data?.message || data?.error || "Khóa truy cập không chính xác"),
            };
        } catch (error) {
            return { ok: false, status: 0, message: "Không thể kết nối máy chủ" };
        }
    }

    async readJsonSafe(response) {
        try {
            return await response.json();
        } catch (error) {
            return null;
        }
    }
}

class AdminLoginPageController {
    constructor(options) {
        this.redirectUrl = options.redirectUrl;
        this.authApi = options.authApi;
        this.keyStore = new AdminAccessKeyStore();
        this.isSubmitting = false;

        this.form = document.getElementById("loginForm");
        this.pwdInput = document.getElementById("passwordInput");
        this.toggleBtn = document.getElementById("btnTogglePwd");
        this.submitBtn = document.getElementById("loginSubmitBtn");
        this.submitText = document.getElementById("loginSubmitText");
        this.errorMsg = document.getElementById("errorMsg");
        this.statusMsg = document.getElementById("loginStatus");
        this.loginBox = document.getElementById("loginBox");
    }

    init() {
        this.bindPasswordToggle();
        this.bindFormSubmit();
        this.tryAutoLogin();
    }

    bindPasswordToggle() {
        if (!this.toggleBtn || !this.pwdInput) return;

        this.toggleBtn.addEventListener("click", (e) => {
            e.preventDefault();
            const show = this.pwdInput.type === "password";
            this.pwdInput.type = show ? "text" : "password";
            this.toggleBtn.setAttribute("aria-pressed", show ? "true" : "false");
            this.toggleBtn.setAttribute("aria-label", show ? "Ẩn mật khẩu" : "Hiện mật khẩu");
            this.toggleBtn.innerHTML = show
                ? `<svg class="eye-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>`
                : `<svg class="eye-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>`;
        });
    }

    bindFormSubmit() {
        if (!this.form || !this.pwdInput) return;

        this.pwdInput.addEventListener("input", () => {
            this.clearFeedback();
        });

        this.form.addEventListener("submit", async (e) => {
            e.preventDefault();
            if (this.isSubmitting) return;

            const password = this.keyStore.normalize(this.pwdInput.value);
            if (!password) {
                this.showError("Vui lòng nhập khóa truy cập!");
                this.pwdInput.focus();
                return;
            }

            this.setSubmitting(true);
            this.clearFeedback();

            const result = await this.authApi.login(password);
            if (result.ok) {
                this.showStatus("Đăng nhập thành công, đang chuyển hướng...");
                this.redirectToDashboard();
                return;
            }

            this.setSubmitting(false);
            this.showError(result.message || "Khóa truy cập không chính xác");
            this.pwdInput.select();
        });
    }

    setSubmitting(submitting) {
        this.isSubmitting = submitting;
        if (this.submitBtn) this.submitBtn.disabled = submitting;
        if (this.submitText) {
            this.submitText.textContent = submitting ? "Đang xác thực..." : "Đăng nhập quản trị";
        }
    }

    clearFeedback() {
        if (this.errorMsg) this.errorMsg.classList.add("hidden");
        if (this.statusMsg) this.statusMsg.classList.add("hidden");
    }

    showError(message) {
        if (this.statusMsg) this.statusMsg.classList.add("hidden");
        if (this.errorMsg) {
            this.errorMsg.textContent = message;
            this.errorMsg.classList.remove("hidden");
        }
        if (this.loginBox) {
            this.loginBox.classList.remove("shake-form");
            void this.loginBox.offsetWidth;
            this.loginBox.classList.add("shake-form");
        }
    }

    showStatus(message) {
        if (this.errorMsg) this.errorMsg.classList.add("hidden");
        if (this.statusMsg) {
            this.statusMsg.textContent = message;
            this.statusMsg.classList.remove("hidden");
        }
    }

    async tryAutoLogin() {
        const result = await this.authApi.verify();
        if (result.ok) {
            this.redirectToDashboard();
        }
    }

    redirectToDashboard() {
        const raw = String(this.redirectUrl || "").trim();
        const dest = raw.endsWith("/") ? raw : `${raw}/`;
        window.location.assign(dest);
    }
}

document.addEventListener("DOMContentLoaded", () => {
    const html = document.documentElement;
    const body = document.body;

    const baseUrl = String(html?.dataset.baseUrl || "").trim().replace(/\/+$/, "");
    const authEndpoint = String(body?.dataset.authEndpoint || "/api/admin/auth.php").trim();
    let adminHomePath = String(body?.dataset.adminHome || "/admin/").trim();
    if (!adminHomePath.startsWith("/")) adminHomePath = `/${adminHomePath}`;
    if (!adminHomePath.endsWith("/")) adminHomePath = `${adminHomePath}/`;

    const authApi = new AdminAuthApiClient(baseUrl, authEndpoint);
    const controller = new AdminLoginPageController({
        redirectUrl: `${baseUrl}${adminHomePath}`,
        authApi,
    });

    controller.init();
});
