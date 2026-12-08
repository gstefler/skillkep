# Microsoft 365 belépés beállítása

Két részből áll:

1. **Egyszer:** egy több-bérlős (multi-tenant) Entra alkalmazás a Skill K.E.P-nek. Ezt használja minden Microsoft 365-ös ügyfélcég.
2. **Cégenként:** a cég bérlőazonosítója (Tenant ID) a Skill K.E.P-ben, és szükség esetén a cég informatikusának egyszeri jóváhagyása.

A háttér és a biztonsági döntések az [ADR-0005](../adr/0005-company-login-methods.md)-ben vannak.

---

## 1. Egyszeri beállítás (Skill K.E.P)

### 1.1 Entra bérlő

Az alkalmazást egy Microsoft Entra bérlőben (tenant) kell regisztrálni.

- Ha van munkahelyi Microsoft-fiókod a Skill K.E.P-hez, lépj be vele a https://entra.microsoft.com oldalra.
- Ha csak személyes Microsoft-fiókod van, hozz létre egy ingyenes Azure-fiókot (https://azure.microsoft.com/free). Ehhez egy „Default Directory” nevű bérlő jön létre; bankkártyát kérnek, de az Entra ID ingyenes szintje nem kerül pénzbe.

Javaslat: az alkalmazás olyan bérlőbe kerüljön, amely hosszú távon a Skill K.E.P-é. Egy regisztráció nem költöztethető másik bérlőbe: új regisztráció új Client ID-t jelent, és minden ügyfélnek újra jóvá kellene hagynia.

**Saját domain (ajánlott, nem kötelező):** az **Entra ID → Domain names → Add custom domain** alatt add hozzá a `skillkep.eu`-t. Az igazoláshoz kapott TXT rekordot vedd fel a Cloudflare-ben. Így a belépéskor a „skillkep.eu” kiadói domain látszik az `onmicrosoft.com` helyett.

### 1.2 Alkalmazás regisztrálása

**Entra ID → App registrations → New registration**

| Mező                    | Érték                                                                                                                                        |
| ----------------------- | -------------------------------------------------------------------------------------------------------------------------------------------- |
| Name                    | `Skill K.E.P` (a felhasználók ezt látják a jóváhagyó ablakban)                                                                               |
| Supported account types | **Multiple Entra ID tenants** (régebbi felirattal: _Accounts in any organizational directory_). Személyes fiókokat engedő opciót ne válassz. |
| Redirect URI            | Platform: **Web**, URI: `https://skillkep.eu/auth/microsoft/callback`                                                                        |

**Register** után az **Overview** oldalon:

- **Application (client) ID** → ez lesz a `MICROSOFT_CLIENT_ID`.

### 1.3 További átirányítási cím (helyi fejlesztéshez)

**Authentication → Web → Add URI:** `http://localhost/auth/microsoft/callback`

Az Entra `localhost` esetén elfogadja a `http`-t. Más címnél csak `https` lehet.

### 1.4 Client secret

**Certificates & secrets → Client secrets → New client secret**

- Description: `skillkep production`
- Expires: **24 months** (ennél hosszabb nem választható)

A létrehozás után a **Value** oszlop tartalmát másold ki azonnal, ez a `MICROSOFT_CLIENT_SECRET`. A _Secret ID_ nem jó. Az érték később nem látható újra.

> Tegyél naptárbejegyzést a lejárat előtt egy hónappal. Lejárt secret mellett senki nem tud Microsofttal belépni. Csere: új secret, Dokploy env frissítése, redeploy, utána a régi törlése.

### 1.5 Jogosultságok

**API permissions:** az alapból ott lévő `Microsoft Graph → User.Read (Delegated)` mellé add hozzá:

**Add a permission → Microsoft Graph → Delegated permissions → OpenId permissions:** `openid`, `profile`, `email`

Admin consent itt nem kell. Ezek alacsony kockázatú jogok, a saját bérlődben nem kell jóváhagyni őket.

### 1.6 Megjelenés (ajánlott)

**Branding & properties:**

- Home page URL: `https://skillkep.eu`
- Logo: a design-system logója (`design-system/logo/`)
- Publisher domain: `skillkep.eu` (ha az 1.1-ben igazoltad)

### 1.7 Kulcsok az élesbe

Dokploy → `skillkep` → `production` → `app` → **Environment**:

```
MICROSOFT_CLIENT_ID=<Application (client) ID>
MICROSOFT_CLIENT_SECRET=<a secret Value mezője>
```

Utána **Deploy**: a környezeti változók csak újraindítás után érvényesek.

Ellenőrzés: egy cég szerkesztőoldalán a Belépési mód listában a „Microsoft 365” már nem „(nincs beállítva)”.

Helyi fejlesztéshez ugyanez a `.env`-be kerül (`APP_URL=http://localhost` mellett).

### 1.8 Kiadói ellenőrzés (nem kötelező)

Ellenőrzés nélkül a jóváhagyó ablakban „nem ellenőrzött” (_unverified_) kiadó szerepel. A belépés így is működik, de szigorúbb ügyfélbérlőkben ilyenkor csak rendszergazda engedélyezheti az alkalmazást (lásd 2.3).

Az ellenőrzéshez cégként kell regisztrálni a Microsoft AI Cloud Partner Programba (Partner Center), és az alkalmazásnak saját kiadói domain kell (1.1). Az ellenőrzés ingyenes, de magánszemélyként nem érhető el.

---

## 2. Cégenként

### 2.1 Bérlőazonosító (Tenant ID)

Egy GUID, például `72f988bf-86f1-41af-91ab-2d7cd011db47`. Két módon szerezheted meg:

- **A cég informatikusától:** Microsoft Entra felügyeleti központ → **Overview** → **Tenant ID**.
- **Magadnak, a cég e-mail-domainjéből:** nyisd meg böngészőben az alábbi címet (a `ceg.hu` helyére a cég domainje kerül):
  `https://login.microsoftonline.com/ceg.hu/v2.0/.well-known/openid-configuration`
  Az `issuer` mezőben lévő GUID a bérlőazonosító.

### 2.2 Beállítás a Skill K.E.P-ben

Superadminként (`admin.skillkep.eu`) vagy a cég disztribútor-adminjaként (`partner.skillkep.eu`): **Cégek → a cég → Cég szerkesztése**

- Belépési mód: **Microsoft 365**
- Microsoft-bérlőazonosító: a 2.1-ben kapott GUID
- Belépési cím: például `cegnev` → `https://cegnev.skillkep.eu`

Ezután vedd fel a cég felhasználóit (tanulók, cégadminisztrátorok) **azzal az e-mail-címmel, amellyel a Microsofttal belépnek**. Általában ez a munkahelyi e-mail-cím; ha a cégnél a belépési név (UPN) eltér tőle, akkor a UPN. Az új felhasználók jelszót nem kapnak, csak egy e-mailt a belépési címmel.

### 2.3 Jóváhagyás (consent)

Az első belépéskor a Microsoft megkérdezi, engedélyezi-e a felhasználó, hogy a Skill K.E.P lássa a nevét és az e-mail-címét. Hogy ki fogadhatja el, az a cég beállításaitól függ:

- **A felhasználók maguk is elfogadhatják:** nincs teendő.
- **„Rendszergazdai jóváhagyás szükséges”** (_Need admin approval_ / _Approval required_) üzenet jelenik meg: a cég egyik rendszergazdájának (Global Administrator, Cloud Application Administrator vagy Application Administrator) egyszer be kell lépnie a cég belépési címén. A jóváhagyó ablakban jelölje be: **„Consent on behalf of your organization”**, majd fogadja el. Ezután mindenki beléphet.

Az informatikusnak elég ennyit küldeni:

> A Skill K.E.P-be a dolgozók a céges Microsoft 365 fiókjukkal lépnek be a https://cegnev.skillkep.eu címen. Az alkalmazás csak a nevet és az e-mail-címet kéri (openid, profile, email, User.Read). Kérjük, egy rendszergazda lépjen be egyszer ezen a címen, és a jóváhagyó ablakban jelölje be a „Consent on behalf of your organization” lehetőséget. A bérlőazonosítójukra (Tenant ID) is szükségünk van.

---

## 3. Hibaelhárítás

| Mit lát a felhasználó                                                                                            | Ok és teendő                                                                                                                                                                                                                                    |
| ---------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A cégszerkesztőben a Microsoft 365 mellett „(nincs beállítva)” áll                                               | Hiányzik a `MICROSOFT_CLIENT_ID` vagy a `MICROSOFT_CLIENT_SECRET`, vagy nem volt redeploy.                                                                                                                                                      |
| `AADSTS50011` (redirect URI mismatch)                                                                            | A regisztrációban nincs pontosan `https://skillkep.eu/auth/microsoft/callback`, vagy az `APP_URL` nem `https://skillkep.eu`.                                                                                                                    |
| `AADSTS7000215` (invalid client secret), vagy a Skill K.E.P-ben: „A(z) Microsoft 365 bejelentkezés nem sikerült” | A secret hibás (a _Secret ID_ került be a _Value_ helyett) vagy lejárt. Az app naplójában (`docker logs skillkep-app-lovk0r-app-1`) ott a pontos hiba.                                                                                          |
| „Need admin approval” / `AADSTS65001`                                                                            | A cég nem engedi a felhasználói jóváhagyást: lásd 2.3.                                                                                                                                                                                          |
| `AADSTS50020` vagy személyes fiók választása                                                                     | Személyes Microsoft-fiókkal nem lehet belépni, csak munkahelyi fiókkal.                                                                                                                                                                         |
| „Ez a Microsoft 365 fiók nem a(z) … szervezetéhez tartozik.”                                                     | Rossz bérlőazonosító van a cégnél, vagy a felhasználó másik cég fiókjával lépett be.                                                                                                                                                            |
| „A(z) … fiók nincs felvéve a(z) … felhasználói közé.”                                                            | Nincs ilyen e-mail-című felhasználó a cégnél. Vedd fel, vagy javítsd az e-mail-címét (lásd 2.2).                                                                                                                                                |
| „Ehhez a felhasználóhoz már egy másik céges fiók tartozik.”                                                      | A felhasználót korábban egy másik Microsoft-fiókkal kötötte össze a rendszer. Egyenként leválasztani a felületen még nem lehet; ha a csere szándékos, a felhasználó `oauth_provider` és `oauth_subject` mezőjét kell kiüríteni az adatbázisban. |
| „A bejelentkezési kérés lejárt vagy érvénytelen.”                                                                | Tíz percnél tovább tartott a belépés, vagy a felhasználó a fő domainen kezdte. Kezdje újra a cég belépési címén.                                                                                                                                |
