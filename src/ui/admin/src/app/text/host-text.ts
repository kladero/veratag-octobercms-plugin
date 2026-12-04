export type VeratagUiText = Readonly<{
  "document.title": string;
  "general.welcome.heading": string;
  "general.welcome.howItWorks": string;
  "general.welcome.connect": string;
  "general.welcome.synchronization": string;
  "general.welcome.frontend": string;
  "general.channel.summary": string;
  "general.setupRequired.detail": string;
  "general.debug.currentTime": string;
  "general.debug.schedulerFlag": string;
  "settings.verification.requireAccess": string;
  "settings.verification.explanation": string;
  "settings.verification.create": string;
  "settings.verification.retainAccess": string;
  "settings.language.serverPreferred": string;
  "settings.language.fallback": string;
  "settings.reset.confirm": string;
  "settings.reset.success": string;
  "settings.reset.partial": string;
  "settings.reset.failure": string;
  "settings.reset.intro": string;
  "settings.reset.localDeletion": string;
  "settings.reset.remoteNote": string;
  "settings.reset.reconnect": string;
  "settings.push.keyExplanation": string;
  "settings.push.endpointExplanation": string;
  "settings.pull.keyExplanation": string;
  "settings.pull.keyUsage": string;
  "settings.pull.schedule": string;
  "settings.mock.endpoint": string;
  "content.overview.itemsExplanation": string;
  "content.overview.countExplanation": string;
  "content.renderScript.intro": string;
  "content.renderScript.detail": string;
  "synchronization.push.description": string;
  "synchronization.pull.description": string;
  "synchronization.pull.configure": string;
  "synchronization.pull.next": string;
  "common.extensionSetup.title": string;
  "common.extensionSetup.action": string;
}>;

export const hostText = {
  "document.title": "vera[tag] October CMS | Kladero",
  "general.welcome.heading":
    "Welcome aboard! The vera[tag] October CMS plugin connects your October CMS site to vera[tag].",
  "general.welcome.howItWorks": "How the vera[tag] October CMS Plugin Works",
  "general.welcome.connect":
    "Connect this vera[tag] plugin to the corresponding channel in the vera[tag] platform.",
  "general.welcome.synchronization":
    "The vera[tag] plugin periodically retrieves content disclosure data or receives it through push synchronization.",
  "general.welcome.frontend":
    "When someone visits your site, this vera[tag] plugin serves the appropriate disclosures.",
  "general.channel.summary":
    "The following channel details are registered for this October CMS site.",
  "general.setupRequired.detail":
    "Connect this October CMS site to its vera[tag] channel by entering the pull synchronization API key under Settings.",
  "general.debug.currentTime": "Current October CMS Time",
  "general.debug.schedulerFlag": "October scheduler enabled",
  "settings.verification.requireAccess":
    "Continue only while you retain administrative access to this October CMS site.",
  "settings.verification.explanation":
    "To connect this October CMS site to vera[tag], verify your domain.",
  "settings.verification.create":
    "The vera[tag] October CMS plugin serves the verification text at the public .well-known URL.",
  "settings.verification.retainAccess":
    "Keep administrative access to the October CMS site after verification.",
  "settings.language.serverPreferred":
    "Site-preferred: serve disclosures in the current October CMS site language.",
  "settings.language.fallback":
    "Use the channel fallback language when the disclosure is unavailable in the October CMS site language.",
  "settings.reset.confirm":
    "This disconnects the vera[tag] channel and permanently deletes locally stored disclosures, cached files and API keys on this October CMS site. This cannot be undone.",
  "settings.reset.success":
    "The vera[tag] October CMS plugin was disconnected and the remote push configuration was removed.",
  "settings.reset.partial":
    "The vera[tag] October CMS plugin was reset locally, but the vera[tag] platform did not confirm removal of its push configuration.",
  "settings.reset.failure":
    "The vera[tag] October CMS plugin could not be reset.",
  "settings.reset.intro":
    "Disconnect this vera[tag] October CMS plugin from the platform.",
  "settings.reset.localDeletion":
    "This deletes the October CMS site’s local disclosure records and API keys and returns the plugin to its initial state.",
  "settings.reset.remoteNote":
    "This does not delete channel data on vera[tag]; it attempts to remove only this site’s push configuration.",
  "settings.reset.reconnect":
    "To reconnect, configure the vera[tag] October CMS plugin again.",
  "settings.push.keyExplanation":
    "A push synchronization API key is unique to this vera[tag] October CMS plugin.",
  "settings.push.endpointExplanation":
    "vera[tag] sends authenticated push updates to this October CMS site at the URL shown below.",
  "settings.pull.keyExplanation":
    "The pull API key authorizes this vera[tag] October CMS plugin to fetch the channel snapshot.",
  "settings.pull.keyUsage":
    "The vera[tag] October CMS plugin uses this key for all pull requests.",
  "settings.pull.schedule":
    "The vera[tag] October CMS plugin synchronizes automatically every 45 minutes.",
  "settings.mock.endpoint":
    "The development mock responder uses the public push endpoint and bearer authentication.",
  "content.overview.itemsExplanation":
    "These items are stored in this vera[tag] October CMS plugin’s local database.",
  "content.overview.countExplanation":
    "The vera[tag] October CMS plugin currently stores the following content items.",
  "content.renderScript.intro":
    "The vera[tag] October CMS plugin caches the renderer locally.",
  "content.renderScript.detail":
    "The cache is maintained by the vera[tag] October CMS plugin.",
  "synchronization.push.description":
    "The vera[tag] October CMS plugin applies authenticated push updates to the local disclosure database.",
  "synchronization.pull.description":
    "The vera[tag] October CMS plugin periodically fetches the channel snapshot from vera[tag].",
  "synchronization.pull.configure":
    "Connect the vera[tag] October CMS plugin by configuring a pull API key.",
  "synchronization.pull.next":
    "The next scheduled pull for this vera[tag] October CMS plugin is:",
  "common.extensionSetup.title": "Plugin setup",
  "common.extensionSetup.action": "Recheck setup",
} satisfies VeratagUiText;
