# A failed ORI publication retries itself; a cast vote shows in the activity

## Why
`OriPublicationService::publish()` logs a failed post and rethrows it, and nothing retries it, so a round whose ORI endpoint was briefly down stays unpublished until a secretary notices. `DecidiqProvider` only knows `vote_initiated` for votes, so a cast vote leaves no trace in the motion's activity.

## What changes
- A publication that fails on a network error or a 5xx answer queues `OriPublicationRetryJob`. The job waits (60 seconds, then doubling up to 6 hours), publishes again through `OriPublicationService::republish()`, and queues a longer wait after another such failure, up to 6 retries. Any other failure, such as a 4xx answer or an unencodable payload, is not retried. The round keeps showing "Publication pending" until `oriPublishedAt` is set.
- A saved ballot publishes a `vote_cast` activity (`VoteCastActivity`). It names the acting user and the round and links to the motion; in a secret round it leaves out the vote value.

## Impact
`lib/Service/OriPublicationService.php`, `lib/Service/OriPublicationRetryPolicy.php`, `lib/BackgroundJob/OriPublicationRetryJob.php`, `lib/Service/VoteCastActivity.php`, `lib/Service/VoteCastingService.php`, `lib/Activity/DecidiqProvider.php` and the activity strings in `l10n/source/`.
