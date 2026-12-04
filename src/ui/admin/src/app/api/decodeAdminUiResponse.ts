import type {
  ChannelVisitorDisclosureLanguageSettings,
  ContentOverviewPage,
  ContentOverviewPageUrlOption,
  HostSetupStatus,
  PullSynchronizationRunResponse,
  PullSynchronizationStatusResponse,
  PushApiStatus,
  PushReceivedLogPage,
  RawDisclosuresResponse,
  RenderScriptSyncStatusResponse,
  SettingsResponse,
  UnregisterFromChannelResult,
  VerificationFileResponse,
} from "./adminUiBridge";

export class VeraTagUiDecodeError extends Error {
  readonly field: string;

  constructor(field: string) {
    super(`Invalid vera[tag] API response at ${field}.`);
    this.name = "VeraTagUiDecodeError";
    this.field = field;
  }
}

export function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === "object" && value !== null && !Array.isArray(value);
}

function isString(value: unknown): value is string {
  return typeof value === "string";
}

function isNullableString(value: unknown): value is string | null {
  return value === null || isString(value);
}

function isBoolean(value: unknown): value is boolean {
  return typeof value === "boolean";
}

function isInteger(value: unknown): value is number {
  return typeof value === "number" && Number.isSafeInteger(value);
}

function isNullableInteger(value: unknown): value is number | null {
  return value === null || isInteger(value);
}

function isListOf<T>(
  value: unknown,
  validate: (entry: unknown) => entry is T,
): value is T[] {
  return Array.isArray(value) && value.every(validate);
}

function isDictionaryOf<T>(
  value: unknown,
  validate: (entry: unknown) => entry is T,
): value is Record<string, T> {
  return isRecord(value) && Object.values(value).every(validate);
}

function isRawIssue(value: unknown): boolean {
  return (
    isRecord(value) &&
    isNullableInteger(value.id) &&
    isString(value.reason) &&
    isString(value.impact) &&
    isString(value.message) &&
    isNullableString(value.detectedAt)
  );
}

function isIssueList(value: unknown): boolean {
  return Array.isArray(value) && value.every(isRawIssue);
}

function isPullAttempt(value: unknown): boolean {
  return (
    isRecord(value) &&
    isInteger(value.httpResponseCode) &&
    isString(value.httpStatusText) &&
    isString(value.message) &&
    isBoolean(value.ok) &&
    isNullableInteger(value.receivedDisclosureEntryCount) &&
    (value.statusSource === "local-plugin" ||
      value.statusSource === "remote-backend-response" ||
      value.statusSource === "remote-http-protocol") &&
    isString(value.updated_at)
  );
}

function isPullStatus(
  value: unknown,
): value is PullSynchronizationStatusResponse {
  return (
    isRecord(value) &&
    isNullableInteger(value.entryCount) &&
    isPullAttempt(value.lastPullSynchronizationStatus) &&
    isNullableString(value.nextPullSynchronizationAt) &&
    isInteger(value.storedContentCount) &&
    isNullableString(value.storedContentSynchronizedAt)
  );
}

function isVisitorLanguage(
  value: unknown,
): value is ChannelVisitorDisclosureLanguageSettings {
  const modes = ["visitor_preferred", "server_preferred", ""];
  const languages = [
    "",
    "bg",
    "hr",
    "cs",
    "da",
    "nl",
    "en",
    "et",
    "fi",
    "fr",
    "de",
    "el",
    "hu",
    "ga",
    "it",
    "lv",
    "lt",
    "mt",
    "pl",
    "pt",
    "ro",
    "sk",
    "sl",
    "es",
    "sv",
  ];
  return (
    isRecord(value) &&
    modes.includes(
      typeof value.preferredMode === "string" ? value.preferredMode : "INVALID",
    ) &&
    languages.includes(
      typeof value.fallbackLanguageBcp47 === "string"
        ? value.fallbackLanguageBcp47
        : "INVALID",
    ) &&
    isBoolean(value.hasBeenSynced)
  );
}

function isHostSetupCheck(value: unknown): boolean {
  return (
    isRecord(value) &&
    isString(value.id) &&
    isString(value.label) &&
    (value.state === "ok" ||
      value.state === "warning" ||
      value.state === "action_required") &&
    isString(value.detail)
  );
}

function isHostSetup(value: unknown): value is HostSetupStatus {
  return (
    isRecord(value) &&
    isString(value.title) &&
    Array.isArray(value.checks) &&
    value.checks.every(isHostSetupCheck) &&
    isString(value.actionLabel) &&
    isBoolean(value.actionRequired)
  );
}

function isCompatibility(value: unknown): boolean {
  return (
    isRecord(value) &&
    (value.status === "ok" ||
      value.status === "update_required" ||
      value.status === "disabled") &&
    isNullableString(value.message)
  );
}

function isCronDebug(value: unknown): boolean {
  return (
    isRecord(value) &&
    isNullableString(value.actualNextScheduledAt) &&
    isNullableInteger(value.actualNextScheduledTimestamp) &&
    isString(value.cronHook) &&
    isBoolean(value.schedulerDisabled) &&
    isBoolean(value.isDueNow) &&
    isNullableString(value.mirroredNextPullSynchronizationAt) &&
    isString(value.hostNowAt) &&
    isInteger(value.hostNowTimestamp)
  );
}

function isSettings(value: unknown): value is SettingsResponse {
  return (
    isRecord(value) &&
    isString(value.apiKey) &&
    isString(value.channelDashboardUrl) &&
    isString(value.channelDisplayName) &&
    isVisitorLanguage(value.channelVisitorDisclosureLanguageSettings) &&
    isCompatibility(value.compatibility) &&
    isBoolean(value.hasConnectedSuccessfullyAtLeastOnce) &&
    (value.hostSetup === undefined || isHostSetup(value.hostSetup)) &&
    isPullAttempt(value.lastPullSynchronizationStatus) &&
    isString(value.veratagDashboardBaseUrl) &&
    (value.backendBaseUrl === undefined || isString(value.backendBaseUrl)) &&
    (value.disclosuresEndpointUrl === undefined ||
      isString(value.disclosuresEndpointUrl)) &&
    (value.useMockData === undefined || isBoolean(value.useMockData)) &&
    (value.cronDebug === undefined || isCronDebug(value.cronDebug))
  );
}

function isVerification(value: unknown): value is VerificationFileResponse {
  return (
    isRecord(value) &&
    isRecord(value.verificationFile) &&
    isBoolean(value.verificationFile.exists) &&
    isString(value.verificationFile.token) &&
    isString(value.verificationFile.url)
  );
}

function isRawPushStatus(value: unknown): boolean {
  return (
    isRecord(value) &&
    isBoolean(value.configured) &&
    isBoolean(value.enabled) &&
    isBoolean(value.hasSecret) &&
    isNullableString(value.secretStub) &&
    isNullableString(value.lastPushAttemptAt) &&
    isNullableString(value.lastPushAttemptStatus) &&
    isNullableString(value.lastPushAttemptStatusMessage) &&
    isNullableString(value.lastSuccessfulPushAt) &&
    isNullableString(value.lastSuccessfulPushMessage)
  );
}

function isChannelPaths(value: unknown): boolean {
  return (
    isRecord(value) &&
    isString(value.channelDashboardPath) &&
    isString(value.channelDisclosureConfigurationsPath) &&
    isString(value.channelDisclosureTextTemplatesPath) &&
    isString(value.channelDisclosurePlacementsPath) &&
    isString(value.channelContentManagementPath) &&
    isString(value.channelSettingsPath)
  );
}

function isConfigurationEntry(value: unknown): boolean {
  return (
    isRecord(value) &&
    isString(value.name) &&
    isIssueList(value.issues) &&
    isListOf(value.placementRefs, isString) &&
    isDictionaryOf(
      value.slots,
      (entry): entry is Record<string, Record<string, unknown>> =>
        isDictionaryOf(
          entry,
          (slot): slot is Record<string, unknown> =>
            isRecord(slot) &&
            ((isString(slot.custom) && Object.keys(slot).length === 1) ||
              (isString(slot.templateRef) && Object.keys(slot).length === 1)),
        ),
    )
  );
}

function isPlacementEntry(value: unknown): boolean {
  return (
    isRecord(value) &&
    isString(value.name) &&
    isIssueList(value.issues) &&
    isRecord(value.schema) &&
    isString(value.schema.schemaName) &&
    isString(value.schema.schemaVersion) &&
    isRecord(value.renderScript) &&
    isString(value.renderScript.fileName) &&
    isString(value.renderScript.scriptReleaseVersion) &&
    value.rawParams !== undefined &&
    isDictionaryOf(value.slotBindings, isString)
  );
}

function isTextTemplateEntry(value: unknown): boolean {
  return (
    isRecord(value) &&
    isString(value.name) &&
    isIssueList(value.issues) &&
    isDictionaryOf(value.texts, isString)
  );
}

function isRawContent(value: unknown): boolean {
  return (
    isRecord(value) &&
    isString(value.contentId) &&
    isString(value.contentType) &&
    isString(value.contentHtmlTag) &&
    value.contentDisplay !== undefined &&
    isNullableString(value.disclosureType) &&
    isNullableString(value.configurationRef) &&
    (value.shouldBeDisclosed === null || isBoolean(value.shouldBeDisclosed)) &&
    isIssueList(value.issues)
  );
}

function isRawPage(value: unknown): boolean {
  return (
    isRecord(value) &&
    isString(value.pageUrl) &&
    Array.isArray(value.content) &&
    value.content.every(isRawContent)
  );
}

function isRawDisclosures(value: unknown): value is RawDisclosuresResponse {
  return (
    isRecord(value) &&
    isRecord(value.channelDetails) &&
    isNullableString(value.channelDetails.displayName) &&
    isChannelPaths(value.channelDetails.paths) &&
    (value.channelDetails.pushApiStatus === null ||
      isRawPushStatus(value.channelDetails.pushApiStatus)) &&
    isDictionaryOf(
      value.configurations,
      (item): item is Record<string, unknown> => isConfigurationEntry(item),
    ) &&
    isDictionaryOf(value.placements, (item): item is Record<string, unknown> =>
      isPlacementEntry(item),
    ) &&
    isDictionaryOf(
      value.textTemplates,
      (item): item is Record<string, unknown> => isTextTemplateEntry(item),
    ) &&
    isListOf(value.pages, (item): item is Record<string, unknown> =>
      isRawPage(item),
    )
  );
}

function isOverviewItem(value: unknown): boolean {
  return (
    isRecord(value) &&
    isString(value.id) &&
    isString(value.pageUrl) &&
    isString(value.contentType) &&
    isString(value.contentHtmlTag) &&
    value.contentDisplay !== undefined &&
    isNullableString(value.disclosureType) &&
    isNullableString(value.configurationRef) &&
    isNullableString(value.configurationName) &&
    (value.isDisclosed === null || isBoolean(value.isDisclosed)) &&
    isIssueList(value.issues)
  );
}

function isPaginated(value: unknown): boolean {
  return (
    isRecord(value) &&
    isInteger(value.totalPages) &&
    isInteger(value.totalElements) &&
    isInteger(value.pageNumber) &&
    isInteger(value.pageSize) &&
    isBoolean(value.first) &&
    isBoolean(value.last) &&
    isInteger(value.numberOfElements) &&
    isBoolean(value.empty)
  );
}

function isContentOverview(value: unknown): value is ContentOverviewPage {
  return (
    isPaginated(value) &&
    isRecord(value) &&
    Array.isArray(value.content) &&
    value.content.every(isOverviewItem)
  );
}

function isUrlOption(value: unknown): value is ContentOverviewPageUrlOption {
  return (
    isRecord(value) && isString(value.pageUrl) && isInteger(value.contentCount)
  );
}

function isContentOverviewUrls(
  value: unknown,
): value is { pageUrls: ContentOverviewPageUrlOption[] } {
  return isRecord(value) && isListOf(value.pageUrls, isUrlOption);
}

function isRendererStatus(value: unknown): boolean {
  return (
    isRecord(value) &&
    isString(value.fileName) &&
    isString(value.requiredVersion) &&
    isNullableString(value.cachedVersion) &&
    isBoolean(value.lastFetchOk) &&
    isNullableString(value.lastFetchErrorMessage) &&
    isNullableString(value.lastFetchAt)
  );
}

function isRenderScriptStatus(
  value: unknown,
): value is RenderScriptSyncStatusResponse {
  return (
    isRecord(value) &&
    isBoolean(value.ok) &&
    isString(value.message) &&
    Array.isArray(value.statuses) &&
    value.statuses.every(isRendererStatus)
  );
}

function isPushStatus(value: unknown): value is PushApiStatus {
  return (
    isRecord(value) &&
    isBoolean(value.configured) &&
    isBoolean(value.enabled) &&
    isNullableString(value.endpointUrl) &&
    isBoolean(value.hasCredential) &&
    isNullableString(value.secretStub) &&
    isNullableString(value.lastPushAttemptAt) &&
    (value.lastPushAttemptStatus === null ||
      value.lastPushAttemptStatus === "SUCCESS" ||
      value.lastPushAttemptStatus === "FAILURE") &&
    isNullableString(value.lastPushAttemptStatusMessage) &&
    isNullableString(value.lastSuccessfulPushAt) &&
    isNullableString(value.lastSuccessfulPushMessage) &&
    isString(value.receivingUrl)
  );
}

function isPushHistoryItem(value: unknown): boolean {
  return (
    isRecord(value) &&
    isInteger(value.id) &&
    isString(value.receivedAt) &&
    isString(value.instruction) &&
    isNullableString(value.ref) &&
    isBoolean(value.appliedSuccessfully) &&
    isNullableString(value.errorMessage)
  );
}

function isPushHistory(value: unknown): value is PushReceivedLogPage {
  return (
    isPaginated(value) &&
    isRecord(value) &&
    Array.isArray(value.content) &&
    value.content.every(isPushHistoryItem)
  );
}

function isResetResult(value: unknown): value is UnregisterFromChannelResult {
  return (
    isRecord(value) &&
    isBoolean(value.ok) &&
    isNullableString(value.backendRemovalWarning)
  );
}

function isPullRun(value: unknown): value is PullSynchronizationRunResponse {
  if (
    !isPullStatus(value) ||
    !("batchId" in value) ||
    !("message" in value) ||
    !("ok" in value)
  ) {
    return false;
  }
  return (
    isInteger(value.batchId) && isString(value.message) && isBoolean(value.ok)
  );
}

function decode<T>(
  value: unknown,
  name: string,
  guard: (value: unknown) => value is T,
): T {
  if (!guard(value)) throw new VeraTagUiDecodeError(name);
  return value;
}

export const decodeSettingsResponse = (value: unknown): SettingsResponse =>
  decode(value, "settings", isSettings);
export const decodeVisitorLanguage = (
  value: unknown,
): ChannelVisitorDisclosureLanguageSettings =>
  decode(value, "visitor language", isVisitorLanguage);
export const decodeHostSetup = (value: unknown): HostSetupStatus =>
  decode(value, "host setup", isHostSetup);
export const decodeVerification = (value: unknown): VerificationFileResponse =>
  decode(value, "verification state", isVerification);
export const decodePullStatus = (
  value: unknown,
): PullSynchronizationStatusResponse =>
  decode(value, "pull status", isPullStatus);
export const decodePullRun = (value: unknown): PullSynchronizationRunResponse =>
  decode(value, "pull result", isPullRun);
export const decodeRawDisclosures = (value: unknown): RawDisclosuresResponse =>
  decode(value, "channel disclosures", isRawDisclosures);
export const decodeOverview = (value: unknown): ContentOverviewPage =>
  decode(value, "content overview", isContentOverview);
export const decodeOverviewUrls = (
  value: unknown,
): { pageUrls: ContentOverviewPageUrlOption[] } =>
  decode(value, "page URL options", isContentOverviewUrls);
export const decodeRenderStatus = (
  value: unknown,
): RenderScriptSyncStatusResponse =>
  decode(value, "renderer synchronization", isRenderScriptStatus);
export const decodePushStatus = (value: unknown): PushApiStatus =>
  decode(value, "push status", isPushStatus);
export const decodePushHistory = (value: unknown): PushReceivedLogPage =>
  decode(value, "push history", isPushHistory);
export const decodeResetResult = (
  value: unknown,
): UnregisterFromChannelResult =>
  decode(value, "disconnect result", isResetResult);
