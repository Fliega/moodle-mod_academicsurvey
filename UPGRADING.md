# Upgrading

Notes for developers and site administrators moving between versions of SmartSurvey.

## 0.1.0

First development version, nothing to upgrade from. The database tables may still change before 1.0.0.

The secret for pseudonyms is created during installation (`respondentsecret` in the plugin configuration). If it is lost or
changed, existing pseudonyms lead to nobody.
