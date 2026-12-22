# Changelog

## 0.3.0

For testing only. There is still no page for creating questions.

- Page for answering with single and multiple choice, matrix, 0 to 10 scale, slider, short and long text, and information blocks.
- Conditions, calculated fields and placeholders react while people answer. The server checks everything again.
- Drafts are saved on the server. In anonymous surveys they stay in the browser tab.
- People can change their answers for as long as the settings allow. They keep the version of the questions they answered.
- Responses are flagged if they were given in a hurry or with the same answer in every row.
- Anonymous surveys store only the day of a response, and not how long it took.
- Guests cannot answer, because they all share one account.
- Database: the time of submission has its own field, and numbers in answers can have up to 16 digits before the point.

## 0.2.0

For testing only. Questions still cannot be created or answered on the page.

- Format for questions, with twelve question types, conditions, calculated fields and placeholders in texts.
- The server checks questions before they are saved, and works out again which answers count when a response is submitted.
- Anonymous surveys cannot store or show anything about the person, and cannot read values from links.
- The page of a survey loads its own script and stylesheet, without requests to other servers.

## 0.1.0

First version, for testing only. Questions cannot be created or answered yet.

- Survey activity with opening and closing dates, repeated responses and time to edit answers.
- Privacy modes: names, pseudonyms or anonymous.
- Surveys of a course can be linked to compare the responses of the same people.
- Activity completion and grade for submitting.
- Backup, restore, duplication, course reset and privacy requests.
