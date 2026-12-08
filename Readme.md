# TYPO3 Extension `md_saml`

Single Sign-on extension for TYPO3. It enables you, to log into the TYPO3 backend or the website frontend by using an
Identity Provider (IdP), for example an ADFS server (Active Directory Federation Services). It is fully configurable via Site Sets and `settings.yaml`.

## Screenshots

TYPO3 login:

<img src="./Documentation/Images/typo3_login.png?raw=true" alt="TYPO3 login" width="346" height="389" style="border:1px solid #999999" />

Frontend login:

<img src="./Documentation/Images/frontend_login.png?raw=true" alt="Frontend login" width="388" height="389" style="border:1px solid #999999" />

## Requirements

- TYPO3 v13.4 || v14.3

## Installation

- Install the extension with the following composer command: `composer req mediadreams/md_saml` or use the extension manager
- In module `Site Configuration` add `MdSaml base configuration (ext:md_saml)` in section `Sets for this Site`
- Activate backend login in the extension configuration. Frontend login is activated in the settings of the extension.
- Configure the extension by overriding the site settings of the extension

## Login and logout flows

- [Backend login](./Documentation/BackendLogin.md)
- [Backend logout](./Documentation/BackendLogout.md)
- [Frontend login](./Documentation/FrontendLogin.md)
- [Frontend logout](./Documentation/FrontendLogout.md)
- [Sudo Mode](./Documentation/SudoMode.md)

## Configuration

### Site Set

The Service Provider (SP) and Identity Provider (IdP) can be configured by adding the settings in the Site Set
`MdSaml base configuration (ext:md_saml)`, which is shipped with this extension.

Include the Site Set `MdSaml base configuration (ext:md_saml)` in the Site Configuration
of your website.

Now modify the settings according to your needs. In order to get your custom
configuration in place, add a Site Set in your site package as shown below:

The following example shows, how to modify the default configuration of ext:md_saml:

`EXT:my_extension/Configuration/Sets/MdSamlOverrides/config.yaml`:

```yaml
name: my_extension/md_saml
label: MdSaml config for my website
dependencies:
  - mediadreams/md_saml
```

`EXT:my_extension/Configuration/Sets/MdSamlOverrides/settings.yaml`:

```yaml
md_saml:
  mdsamlSpBaseUrl: 'https://www.domain.com'

  be_users:
    databaseDefaults:
      usergroup: 3
      lang: 'de'

  fe_users:
    saml:
      sp:
        entityId: '/login/?loginProvider=1648123062&mdsamlmetadata'
        assertionConsumerService:
          url: '/login/?loginProvider=1648123062&login-provider=md_saml&login_status=login&acs&logintype=login'

  saml:
    sp:
      # Path to the PEM files (absolute, relative to the web root or EXT:)
      x509cert: 'EXT:my_extension/Resources/Private/Saml/sp.crt'
      # Keep the private key outside of your repository and web root
      privateKey: '/var/secrets/saml/sp.key'

    idp:
      entityId: 'https://auth.myprovider.de/adfs/services/trust'
      singleSignOnService:
        url: 'https://auth.myprovider.de/adfs/ls/'

      singleLogoutService:
        url: 'https://auth.myprovider.de/adfs/ls/'
        # Leave url empty or omit singleLogoutService entirely if your IdP does not support SLO.

      x509cert: 'EXT:my_extension/Resources/Private/Saml/idp.crt'

baseVariants:
  - condition: 'applicationContext == "Development"'
    md_saml:
      mdsamlSpBaseUrl: "https://mysite.ddev.site"

  - condition: 'applicationContext == "Testing"'
    md_saml:
      mdsamlSpBaseUrl: "https://test.domain.com"
```

As you can see, you can use `baseVariants` in your configuration in order to
configure different setups.

ATTENTION<br>
Environment variables (`%env()%`) can not be used in site sets: TYPO3 loads the
`settings.yaml` of a site set without resolving placeholders on purpose. If you
want to use env vars, do it in the general site configuration in
`<project-root>/config/sites/<identifier>/settings.yaml`. Add following in the
settings file:

```yaml
md_saml:
  mdsamlSpBaseUrl: '%env(SAML_BASE_DOMAIN)%'
```

Please read the next section before you put sensitive values like the private
key into this file.

#### Editing settings in the backend module "Settings"

All settings of ext:md_saml (except `md_saml.saml.sp.privateKey`) can be edited
in the backend module `Site Management -> Settings`. Values changed there are
written to `<project-root>/config/sites/<identifier>/settings.yaml`.

ATTENTION<br>
Whenever the settings form is saved, TYPO3 rewrites the **complete** file
`config/sites/<identifier>/settings.yaml` and resolves all `%env()%`
placeholders in it, also for settings that are not shown in the backend module.
Afterwards the file contains the plain values of your environment variables,
and all comments in the file are lost. This is TYPO3 core behaviour and not
specific to ext:md_saml.

So, in order to keep your private key out of this file, **do not** put the key
content (or an `%env()%` placeholder with the key content) into
`config/sites/<identifier>/settings.yaml`. Use one of the following options
instead:

- **Recommended: use a file path.** `md_saml.saml.sp.privateKey` accepts the
  path to the PEM file (absolute, relative to the web root or `EXT:`). A path is
  no secret, so it does not matter if it ends up in the file:

  ```yaml
  md_saml:
    saml:
      sp:
        privateKey: '/var/secrets/saml/sp.key'
  ```

  If the path differs between environments, you can also use a placeholder,
  e.g. `privateKey: '%env(SAML_SP_PRIVATE_KEY_FILE)%'`, as long as the variable
  only holds the path.

- **Use an event listener.** Set the key in a listener for
  `Mediadreams\MdSaml\Event\AfterSettingsAreProcessedEvent`. Paths are resolved
  before this event is dispatched, so the value must be the raw base64 content
  (no `-----BEGIN/END-----` headers, no line breaks):

  ```php
  use Mediadreams\MdSaml\Event\AfterSettingsAreProcessedEvent;
  use TYPO3\CMS\Core\Attribute\AsEventListener;

  #[AsEventListener('my-extension/md-saml-private-key')]
  final class SetSamlPrivateKey
  {
      public function __invoke(AfterSettingsAreProcessedEvent $event): void
      {
          $settings = $event->getSettings();
          $settings['saml']['sp']['privateKey']
              = (string)getenv('SAML_SP_PRIVATE_KEY');
          $event->setSettings($settings);
      }
  }
  ```

If you do not want anybody to save the settings in the backend module at all,
restrict the access to the module for your backend users.

General information on site sets can be found
[here](https://docs.typo3.org/m/typo3/reference-coreapi/main/en-us/ApiOverview/SiteHandling/SiteSets.html).

#### SAML

- Set a base url in `md_saml.mdsamlSpBaseUrl` for all endpoints
- Generate a certificate for the Service Provider (SP)<br>
`openssl req -newkey rsa:3072 -new -x509 -days 3652 -nodes -out sp.crt -keyout sp.key`
- Configure the IdP's Single Logout Service endpoint in `md_saml.saml.idp.singleLogoutService.url`.<br>
  If your IdP does not support Single Logout (e.g. Google Workspace), leave the value empty or omit
  the `singleLogoutService` key entirely. The extension will then skip the SAML SLO round-trip and
  fall back to standard TYPO3 session termination on logout.
- Set `md_saml.saml.sp.x509cert` and `md_saml.saml.sp.privateKey` to the generated files.
  You can either provide the **file path** to the PEM file (recommended):<br>
  `md_saml.saml.sp.x509cert: '/path/to/sp.crt'`<br>
  `md_saml.saml.sp.privateKey: '/path/to/sp.key'`<br>
  Or paste the **raw base64 content** directly (strip the `-----BEGIN/END-----` headers and all line breaks first).

**Backend**

Activate backend login in the extension configuration. Go to
`Settings -> Extension Configuration -> md_saml` and check/uncheck the checkbox.

- `md_saml.be_users.saml.sp.entityId`<br>
Identifier of the backend (TYPO3) SP entity  (must be a URI)<br>
ATTENTION: `mdsamlSpBaseUrl` will be attached automatically<br>
Default: `/typo3/index.php?loginProvider=1648123062&mdsamlmetadata`
- `md_saml.be_users.saml.sp.assertionConsumerService.url`<br>
Specifies info about where and how the <AuthnResponse> message of a backend (TYPO3) login MUST be returned to the
requester, in this case our SP.<br>
Default: `/typo3/index.php?loginProvider=1648123062&login-provider=md_saml&login_status=login&acs`

**Frontend**

By default frontend login is enabled and it will load a different login template.
Deactivate the frontend login by setting `md_saml.fe_users.active = false`.

- `md_saml.fe_users.saml.sp.entityId`<br>
Identifier of the frontend SP entity  (must be a URI)<br>
ATTENTION: `mdsamlSpBaseUrl` will be attached automatically<br>
Example (just replace the speaking path ("/login/") according to your needs): `/login/?loginProvider=1648123062&mdsamlmetadata`
- `md_saml..fe_users.saml.sp.assertionConsumerService.url`<br>
Specifies info about where and how the <AuthnResponse> message of a frontend login MUST be returned to the requester,
in this case our SP.<br>
Example (just replace the speaking path ("/login/") according to your needs): `/login/?loginProvider=1648123062&login-provider=md_saml&login_status=login&acs&logintype=login`

**Note**

All default settings, which are configured in `md_saml.saml` can be overwritten for backend or
frontend needs with properties in `md_saml.be_users.saml...` (backend) and
`md_saml.fe_users.saml...` (frontend).

As underlying SAML toolkit the library of OneLogin is used (no account with OneLogin is needed!).
See full [documentation](https://github.com/onelogin/php-saml) for details on the configuration.

#### Users

**Backend**

- `md_saml.be_users.createIfNotExist`<br>
Decide whether a new backend user should be created (Default = 1)
- `md_saml.be_users.updateIfExist`<br>
Decide whether a backend user should be updated (Default = 1)
- `md_saml.be_users.databaseDefaults`...<br>
This section allows you to set defaults for a newly created backend user. You can add any fields of the database here.<br>
Example: `md_saml.be_users.databaseDefaults.usergroup = 123` will create a new user with usergroup 123 attached.

**Frontend**

- `md_saml.fe_users.createIfNotExist`<br>
Decide whether a new frontend user should be created (Default = 1)
- `md_saml.fe_users.updateIfExist`<br>
Decide whether a frontend user should be updated (Default = 1)
- `md_saml.fe_users.databaseDefaults`...<br>
This section allows you to set defaults for a newly created frontend user. You can add any fields of the database here.<br>
Example: `md_saml.fe_users.databaseDefaults.usergroup = 123` will create a new user with usergroup 123 attached.<br>
ATTENTION: `md_saml.fe_users.databaseDefaults.pid` will be used as storage for newly created fe_users.

#### SSO

The returned value of the SSO provider can be anything. With the following configuration set the names of the returned
values to the ones needed in TYPO3:

**Backend**

- `md_saml.be_users.transformationArr`<br>
Example: `md_saml.be_users.transformationArr.username = http://schemas.microsoft.com/ws/2008/06/identity/claims/windowsaccountname` <br>
The above example shows the returning value of an ADFS server, which contains the username for TYPO3.

**Frontend**

- `md_saml.fe_users.transformationArr`<br>
Example: `md_saml.fe_users.transformationArr.username = http://schemas.microsoft.com/ws/2008/06/identity/claims/windowsaccountname` <br>
The above example shows the returning value of an ADFS server, which contains the username for a frontend user.

#### Matching existing users

By default, an existing user is matched by `username` alone. If `username` is mapped to a value that can
change at the IdP (e.g. an email address), a user record can no longer be found once that value changes,
and (with `createIfNotExist = 1`) a duplicate record gets created instead.

To avoid this, map a SAML attribute that stays constant for the lifetime of the IdP account to
`md_saml_identity` — for both backend and frontend the same way as any other field in `transformationArr`:

- `md_saml.be_users.transformationArr.md_saml_identity`<br>
- `md_saml.fe_users.transformationArr.md_saml_identity`<br>

When present in the assertion, the existing record is looked up by `md_saml_identity` *before* `username`,
so the same local record is kept even if `username` changes later on. `md_saml_identity` is backfilled
automatically from the first login after it is mapped - no manual migration is needed.

**Security:** only map an attribute that is fully IdP-controlled, never reassigned to a different person,
and not editable by end users themselves. Whoever presents this value in a future login is matched onto -
and logged in as - the existing local record that already holds it. This requirement already applies to
`username` today; mapping `md_saml_identity` extends it to a second field, it does not relax it.

Which attribute to use depends on the IdP - see the commented example and its trade-offs in
`Configuration/Sets/MdSamlBase/settings.yaml`. In short: for ADFS/on-prem AD, `objectGUID` is the most
durable choice but needs a custom claim rule (it's binary and has no ready-made claim type); the
`primarysid` claim (the user's AD `objectSID`) is easier to set up via the standard "Send LDAP Attributes
as Claims" rule and works in practice, but isn't perfectly immutable - it changes on account
deletion/recreation or on a domain/forest migration without preserved `sIDHistory`. For Azure AD/Entra ID,
the Entra Object ID claim (`.../identity/claims/objectidentifier`) is the equivalent stable choice.

### ADFS

The following steps are an example on how to configure an ADFS server as IdP (Identity Provider).

Since I don't have the configuration in english, the following section is available in german only. I am sorry for that!

- Get SP (Service Provider) meta data. Log into TYPO3 (important!) and call `/typo3/index.php?loginProvider=1648123062&mdsamlmetadata&loginType=backend`
for the backend configuration and `/typo3/index.php?loginProvider=1648123062&mdsamlmetadata&loginType=frontend` for the
frontend configuration.
- Neue `Vertrauensstellung der vertrauenden Seite` erstellen

    1. Willkommen

        - Modus `Ansprüche unterstützen` auswählen
        - Knopf `Start` klicken

    2. Datenquelle auswählen

        - Option `Daten über vertrauende Seite aus einer Datei importieren` auswählen
        - XML der Metadaten aus dem ersten Schritt auswählen
        - Knopf `Weiter` klicken

    3. Anzeigennamen angeben

        - Einen Wert für `Anzeige Name` eintragen
        - `Weiter` klicken

    4. Zugriffssteuerungsrichtline auswählen

        - Im Feld `Wählen Sie eine Zugriffssteuerungsrichtlinie aus`, den `Zugriff-OTP` auswählen
        - `Weiter` klicken

    5. Bereit zum Hinzufügen der Vertrauensstellung

        - Daten prüfen und `Weiter` klicken

    6. Fertig stellen

        - `Schließen` klicken

- Die `Ansprucheaustellungsrichtlinie für diese Anwendung konfigurieren` prüfen
- Neue Regel mit `Regel hinzufügen ...` hinzufügen
- Im Feld `Anspruchsregelvorlage` die Option `Ansprüche mithilfe einer benutzerdefinierten Regel senden` auswählen und `Weiter` klicken
- Im Feld `Anspruchsregelname` den Wert `Name Identifier` eingeben
- Im Feld `Benutzerdefinierte Regel` folgendes eingeben:<br>
`c:[Type == "http://schemas.microsoft.com/ws/2008/06/identity/claims/windowsaccountname"] => issue(Type = "http://schemas.xmlsoap.org/ws/2005/05/identity/claims/nameidentifier", Issuer = c.Issuer, OriginalIssuer = c.OriginalIssuer, Value = c.Value, ValueType = c.ValueType, Properties["http://schemas.xmlsoap.org/ws/2005/05/identity/claimproperties/format"] = "urn:oasis:names:tc:SAML:1.1:nameid-format:WindowsDomainQualifiedName");`
- Knopf `Fertig stellen` klicken
- Neue Regel hinzufügen mit klick auf `Regel hinzufügen ...`
- Im Feld `Anspruchsregelvorlage` den Wert `Ansprüche mithilfe einer benutzerdefinierten Regel senden` auswählen und `Weiter` klicken
- Im Feld `Anspruchsregelname` den `Data Rule` eingeben
- Im Feld `Benutzerdefinierte Regel` folgendes eingeben:<br>
`c:[Type == "http://schemas.microsoft.com/ws/2008/06/identity/claims/windowsaccountname", Issuer == "AD AUTHORITY"] => issue(store = "Active Directory", types = ("http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress", "http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname", "http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname", "http://schemas.microsoft.com/ws/2008/06/identity/claims/windowsaccountname", "distinguishedName", "memberOf"), query = ";mail,displayName,sn,sAMAccountName,distinguishedName,memberOf;{0}", param = c.Value);`
- Knopf `Fertig stellen` klicken
- Die `Ansprucheaustellungsrichtlinie` mit `OK` verlassen

ACHTUNG:<br>Die Reihenfolge der Regeln ist wichtig! Die erste muss die `Name Identifier` Regel sein!

Als letztes muss noch im Reiter `Bezeichner` der `Vertrauensstellung` im Feld `Bezeichner der vertrauenden Seite` der
Wert, der in `md_saml.mdsamlSpBaseUrl` eingegeben werden.

### TYPO3

#### General

<ul>
    <li>
        In `settings.php` or `additional.php` the `['BE']['cookieSameSite']` must be set to `lax`:<br>
        <pre><code>$GLOBALS['TYPO3_CONF_VARS']['BE']['cookieSameSite'] = 'lax'</code></pre>
    </li>
    <li>
        In `Site Configuration` set the value of `Entry Point` (`base`) to a full qualified entry point.
        For example set `https://www.domain.tld/` instead of just using `/`.
    </li>
</ul>

#### Site Config

```yaml
errorHandling:
    errorCode: 403
    errorHandler: PHP
    errorPhpClassFQCN: Mediadreams\MdSaml\Error\ForbiddenHandling
```

#### Change User Event

event to customize user data before insert/update on login

```php
namespace XXX\XXX\EventListener;

use Mediadreams\MdSaml\Event\ChangeUserEvent;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class AddGroupChangeUserEventListener {

  protected int $adminGroupUid = 3;

  // SSO User Changes
  public function __invoke(ChangeUserEvent $event): void
  {
      // get current data
      $userData = $event->getUserData();
      $email = $userData['email'] ?? null;
      // some conditions, if true add group
      if (1) {
          $usergroups = GeneralUtility::intExplode(',', $userData['usergroup']);
          $usergroups[] = $this->adminGroupUid;
          // change some data
          $userData['usergroup'] = implode(',', $usergroups);
          // save new data
          $event->setUserData($userData);
      }
  }
}
```

You must register the event listener in `Services.yaml`

## FAQ

<dl>
    <dt>Is is possible, to remove the default login with username and password?</dt>
    <dd>
        Yes, just add following line in the `ext_localconf.php` of your the extension:<br>
        <pre><code>unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['backend']['loginProviders'][1433416747]);</code></pre>
    </dd>
    <dt>I get a `1648646492 RuntimeException, The site configuration could not be resolved.`</dt>
    <dd>
        Make sure, that the domain of your website is configured in the site configuration
        (`sites/identifier/config.yaml`) for `base`.
    </dd>
    <dt>The template for the frontend login is not loaded.</dt>
    <dd>
        If the website uses a mixed setup consisting of a TypoScript template (sys_template)
        and site sets, it is important to uncheck the "Clear" flag for constants and setup in the
        TypoScript template. If the "Clear" flag is checked (default), TypoScript settings
        from site sets are cleared and do therefore not apply.
    </dd>
</dl>

## Troubleshooting

If your login fails with the parameter `?commandLI=setCookie` (typo3/index.php?commandLI=setCookie), please make sure,
that you have set `$GLOBALS['TYPO3_CONF_VARS']['BE']['cookieSameSite'] = 'lax'`.

## Bugs and Known Issues

If you find a bug, it would be nice if you add an issue on [Github](https://github.com/cdaecke/md_saml/issues).

# THANKS

Thanks a lot to all who make this outstanding TYPO3 project possible!

## Credits

- Thanks to the guys at OneLogin who provide the [SAML toolkit for PHP](https://github.com/onelogin/php-saml), which I use.
- Extension icon by [Font Awesome](https://fontawesome.com/icons/key?s=solid).
