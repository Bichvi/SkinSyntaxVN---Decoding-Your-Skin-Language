# Release remaining read-only Studio polling session locks

Baseline/deployed main: `008d5679beb37f87c3e1adc51598b461924025f7`.
The remaining agent-run, campaign detail and job-status polls call the optional AI
service while holding the PHP session file. Requests to other admin pages in that
same browser queue behind them. After leaving the Studio page, report reloads
correctly hit Redis (12.34 seconds cold, 1.64 seconds warm); with Studio polling
active, even the warm request could wait approximately 12 seconds.

Close the PHP session after the unchanged admin guard in getJobStatus, listAgentRuns,
getAgentRun and getCampaign. They do not write session state. Mutation/CSRF handlers
are unchanged. Existing listCampaigns, health and video reads already release it.

Verification: `studio-poll-session.cjs` invokes each real PHP controller method
against a four-second HTTP mock in an isolated local Docker network. A concurrent
read of the same session blocks before the fix, then completes while the original
poll is still pending after it. The original controller is mounted only in the test
container at `/tmp/studio-poll-before.php`. Fixtures are forbidden against other
Mongo/database settings. PHP contracts and browser shell regression also run.

Graph impact was attempted for listAgentRuns/getCampaign (UNKNOWN); direct methods,
their read-only Flask routes, session use and Studio polling callers were inspected.
No database, cache TTL, media, permission or external API contract changes.

Earlier production verification: work page 4.73 seconds cold / 1.51 seconds warm;
Studio 6.09 seconds (formerly 31.29); video JSON 5.27 seconds (formerly 13.37),
264 cards preserved. Both Three.js vendor files return 200. Duplicate Live banner
action is absent. Three workers register all required queues, dependency health is
`ok`, Vietnamese TTS produced a valid WAV, and a one-second internal render returned
a valid 99,295-byte MP4. Public smoke routes return complete 200 responses.

Saved terminal failures remain visible (140 FAILED, 23 AUTO_REPAIR_EXHAUSTED) and one
job awaits explicit script approval. Worker recovery does not silently override
these workflow decisions. No external RTMP destinations are configured.
