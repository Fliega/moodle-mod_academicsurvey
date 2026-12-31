# Privacy in Academic Survey

This page describes what the plugin stores in each privacy mode, how results protect small groups, and which limits
remain. An overview is in the [reference](reference.md#security-and-privacy).

## Privacy modes

| Mode | Stored with the response | Can the site find the responses of a person? |
| --- | --- | --- |
| Store names | User id | Yes |
| Store a pseudonym | Key computed from the user id and a secret of the site | Yes, by computing the key again |
| Anonymous | Neither | No |

In all modes, the plugin stores who has submitted and how often, without a link to the response. The log of Moodle also
records who submitted and when. The mode is locked once somebody has started to answer.

Anonymous surveys store only the day of a response, and not how long it took, because the log of Moodle would otherwise
lead from the time to the person.

## Limits of anonymity

"Anonymous" has limits: somebody with access to the database, the server logs or a backup with user data may be able to
draw conclusions from the order and time of submissions. Whether this is sufficient for a study has to be decided by the
responsible ethics board.

## Small groups in results

Results are shown only if enough people have answered. The smallest group is a setting of the survey. In surveys without
names it has to be at least 3, and it can only be raised once somebody has started to answer. The rule also applies to
texts and files, which appear without a date and in no particular order.

Surveys without names allow only one filter or comparison at a time, because several of them together could identify
individuals. Somebody who looks at the results repeatedly while answers come in can still see what has changed. It is
therefore best to wait until the survey has closed.

## Exports with one row for each response

Tables with one row for each response are different, because a row shows everything a person has answered. In surveys
without names, these tables have no names, times or texts, are not in the order of the responses, and hide choices that
few people made. Numbers, places in rankings and points are not hidden. Several answers together can still be enough to
recognise somebody. Such files have to be stored as carefully as personal data.

## Uploaded files

In surveys without names, uploaded files are stored without the person. The files themselves can still contain a name,
for example in their properties, and anonymous surveys warn about that. Files that nobody submits are deleted after two
days.

## Messages and webhooks

Messages and webhooks follow the same modes. In surveys that store names, they can start right after a response and
contain its answers. In all others, new responses are collected. Once a day, if there are at least as many as the
smallest group, staff learn how many of them meet the condition, or only that some do if the number is too small.
Conditions that fit only one person can still reveal something about them, so they should be kept simple.

The data sent by webhooks is described in [Webhooks](webhooks.md).

## Reports across courses

Reports across courses contain no texts, files or names. Each survey keeps its own smallest group there, and a total
appears only if it does not reveal a small group.

The page *Changes over time* matches people by user or pseudonym and shows results only if enough people have answered
both surveys, without showing who they are. It is not available for anonymous surveys.

## Limits for responses

When a limit is reached, people who start the survey notice it. In surveys without names, a limit with a condition has
to be at least as large as the smallest group. Once somebody has submitted a response, it can only be removed, not added
or changed.

## Separate groups

If the course uses separate groups, teachers who see only their own groups get only the responses of these groups in the
table with one row for each response, and only messages about these. All other results of a survey are not limited by
group: numbers, texts and files are those of everybody, also in surveys that store names. The permission to view reports
should be given only to people who may see them.

## Requests, backup and restore

Responses with names or pseudonyms are exported and deleted through the Privacy API of Moodle. When a backup is restored
on another site, pseudonyms are removed, because only the original site can compute them.
