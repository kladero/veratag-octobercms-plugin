import { isRecord, VeraTagUiDecodeError } from "../api/decodeAdminUiResponse";

export type VeratagAdminPage =
  | "general"
  | "disclosures"
  | "synchronization"
  | "settings";

export type VeratagAdminConfig = Readonly<{
  currentPage: VeratagAdminPage;
  cmsDisplayName: "October CMS";
  cmsKind: "plugin";
  restApiBaseUrl: string;
  authHeaders: Readonly<Record<string, string>>;
  assetBaseUrl: string;
  iconsBaseUrl: string;
  statusIcons: Readonly<{ success: string; failure: string }>;
  formIcons: Readonly<{
    selectChevron: string;
    server: string;
    userRound: string;
  }>;
  channelDashboardUrl: string;
  settingsPageUrl: string;
  currentUserDisplayName: string;
  userLanguage: string;
  wordmarkUrl: string;
}>;

function field(value: unknown, name: string, allowEmpty = false): string {
  if (typeof value !== "string" || (!allowEmpty && value.trim() === "")) {
    throw new VeraTagUiDecodeError(`bootstrap.${name}`);
  }
  return value;
}

function localUrl(value: unknown, name: string): string {
  const url = field(value, name);
  if (url.startsWith("/") && !url.startsWith("//") && !url.includes("\\")) {
    return url;
  }
  const candidate = new URL(url, window.location.href);
  if (
    candidate.origin !== window.location.origin ||
    !url.startsWith(window.location.origin)
  ) {
    throw new VeraTagUiDecodeError(`bootstrap.${name}`);
  }
  return url;
}

export function loadVeratagAdminConfig(): VeratagAdminConfig {
  const value: unknown =
    "veratagAdminConfig" in window ? window.veratagAdminConfig : undefined;
  if (!isRecord(value)) {
    throw new VeraTagUiDecodeError("bootstrap.veratagAdminConfig");
  }
  const page = value.currentPage;
  if (
    page !== "general" &&
    page !== "disclosures" &&
    page !== "synchronization" &&
    page !== "settings"
  ) {
    throw new VeraTagUiDecodeError("bootstrap.currentPage");
  }
  if (value.cmsDisplayName !== "October CMS" || value.cmsKind !== "plugin") {
    throw new VeraTagUiDecodeError("bootstrap.cms identity");
  }
  if (
    !isRecord(value.authHeaders) ||
    Object.keys(value.authHeaders).length === 0
  ) {
    throw new VeraTagUiDecodeError("bootstrap.authHeaders");
  }
  const headers: Record<string, string> = {};
  for (const [name, header] of Object.entries(value.authHeaders)) {
    if (
      !/^[a-z0-9-]{1,80}$/i.test(name) ||
      typeof header !== "string" ||
      header.length === 0
    ) {
      throw new VeraTagUiDecodeError("bootstrap.authHeaders");
    }
    headers[name] = header;
  }
  if (!isRecord(value.statusIcons) || !isRecord(value.formIcons)) {
    throw new VeraTagUiDecodeError("bootstrap.icons");
  }
  const language = field(value.userLanguage, "userLanguage");
  if (!/^[a-z]{2,3}(?:-[a-zA-Z0-9]{2,8})*$/.test(language)) {
    throw new VeraTagUiDecodeError("bootstrap.userLanguage");
  }
  const dashboardUrl = field(value.channelDashboardUrl, "channelDashboardUrl");
  if (!dashboardUrl.startsWith("https://")) {
    throw new VeraTagUiDecodeError("bootstrap.channelDashboardUrl");
  }
  return {
    currentPage: page,
    cmsDisplayName: "October CMS",
    cmsKind: "plugin",
    restApiBaseUrl: localUrl(value.restApiBaseUrl, "restApiBaseUrl"),
    authHeaders: headers,
    assetBaseUrl: localUrl(value.assetBaseUrl, "assetBaseUrl"),
    iconsBaseUrl: localUrl(value.iconsBaseUrl, "iconsBaseUrl"),
    statusIcons: {
      success: localUrl(value.statusIcons.success, "statusIcons.success"),
      failure: localUrl(value.statusIcons.failure, "statusIcons.failure"),
    },
    formIcons: {
      selectChevron: localUrl(
        value.formIcons.selectChevron,
        "formIcons.selectChevron",
      ),
      server: localUrl(value.formIcons.server, "formIcons.server"),
      userRound: localUrl(value.formIcons.userRound, "formIcons.userRound"),
    },
    channelDashboardUrl: dashboardUrl,
    settingsPageUrl: localUrl(value.settingsPageUrl, "settingsPageUrl"),
    currentUserDisplayName: field(
      value.currentUserDisplayName,
      "currentUserDisplayName",
      true,
    ),
    userLanguage: language,
    wordmarkUrl: localUrl(value.wordmarkUrl, "wordmarkUrl"),
  };
}
