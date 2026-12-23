# Webhooks in Academic Survey

Webhooks send data about responses to other servers. They are off by default.

## Allowing webhooks

An administrator allows webhooks under *Site administration > Plugins > Activity modules > Academic Survey* and lists
the servers that surveys may send data to, one on each line. An entry such as `*.example.com` allows all servers below
that domain. Webhooks use HTTPS only. The list of blocked hosts in the HTTP security settings of Moodle applies as well.

Teachers can then add webhooks to their surveys in advanced mode.

## Data

The plugin sends a POST request with JSON:

```json
{
  "action": "action_1",
  "survey": {"cmid": 12, "courseid": 3},
  "response": {"id": 45, "timesubmitted": 1767268800, "answers": {"q_1": 9}}
}
```

`answers` leaves out hidden values with the name of the person, and calculated fields that use them. The answers can
still contain personal data.

Surveys without names send `"digest": {"matches": 7, "total": 20}` instead of `response`. `matches` is `null` if the
number could lead to individuals.

## Delivery

Requests are sent by cron. If the other server does not answer with a status from 200 to 299, Moodle tries again later.
