# Google Workspace belépés beállítása

Két részből áll:

1. **Egyszer:** egy Google Cloud projekt OAuth klienssel a Skill K.E.P-nek. Ezt használja minden Google Workspace-es ügyfélcég.
2. **Cégenként:** a cég Workspace-domainje a Skill K.E.P-ben, és ha a cég korlátozza a külső alkalmazásokat, az informatikusa engedélyezi a miénket.

A háttér és a biztonsági döntések az [ADR-0005](../adr/0005-company-login-methods.md)-ben vannak.

---

## 1. Egyszeri beállítás (Skill K.E.P)

### 1.1 Projekt

Lépj be a https://console.cloud.google.com oldalra. Személyes Gmail-fiók is jó, de érdemes egy második tulajdonost (Owner) is felvenni az **IAM** alatt, hogy egy fiók elvesztése ne zárjon ki.

Projektválasztó → **New project** → név: `Skill K.E.P` → **Create**.

### 1.2 Google Auth Platform (consent screen)

Menü → **Google Auth Platform** (régebbi néven: _APIs & Services → OAuth consent screen_) → **Get started**

| Lépés               | Érték                            |
| ------------------- | -------------------------------- |
| App name            | `Skill K.E.P`                    |
| User support email  | a saját címed vagy egy közös cím |
| Audience            | **External**                     |
| Contact information | a saját címed                    |

Fogadd el a feltételeket → **Create**.

### 1.3 Branding

**Branding** fül:

- **Logót ne tölts fel.** Logóval az alkalmazás csak márkaellenőrzés (brand verification) után kerülhet élesbe, ahhoz pedig nyilvános főoldal és adatvédelmi tájékoztató kellene.
- **Authorized domains:** `skillkep.eu`
- A többi mező (főoldal, adatvédelem, ÁSZF) maradhat üresen.

Márkaellenőrzés nélkül a belépéskor a Google a `skillkep.eu` domaint mutatja az alkalmazás neve helyett. Szerződött cégeknél ez elfogadható.

### 1.4 Data Access (scope-ok)

**Data Access → Add or remove scopes:** jelöld be ezt a hármat:

- `openid`
- `.../auth/userinfo.email`
- `.../auth/userinfo.profile`

Mind „non-sensitive”, ezért nem kell hozzájuk Google-ellenőrzés. Más scope-ot ne adj hozzá.

### 1.5 Élesítés

**Audience → Publishing status → Publish app** → megerősítés. Az állapot legyen **In production**.

Tesztállapotban (Testing) is be lehetne lépni, de az élesben ne maradjon úgy.

### 1.6 OAuth kliens

**Clients → Create client**

| Mező                          | Érték                                                                                                       |
| ----------------------------- | ----------------------------------------------------------------------------------------------------------- |
| Application type              | **Web application**                                                                                         |
| Name                          | `Skill K.E.P production`                                                                                    |
| Authorized JavaScript origins | üresen marad                                                                                                |
| Authorized redirect URIs      | `https://skillkep.eu/auth/google/callback` és (helyi fejlesztéshez) `http://localhost/auth/google/callback` |

**Create** után a felugró ablakból másold ki azonnal:

- **Client ID** → `GOOGLE_CLIENT_ID`
- **Client secret** → `GOOGLE_CLIENT_SECRET`

A secretet a Google csak most mutatja meg, később nem látható újra. Ha elveszett, a kliensnél **Add secret** kell, majd a régi törlése.

### 1.7 Kulcsok az élesbe

Dokploy → `skillkep` → `production` → `app` → **Environment**:

```
GOOGLE_CLIENT_ID=<Client ID>
GOOGLE_CLIENT_SECRET=<Client secret>
```

Utána **Deploy**: a környezeti változók csak újraindítás után érvényesek.

Ellenőrzés: egy cég szerkesztőoldalán a Belépési mód listában a „Google Workspace” már nem „(nincs beállítva)”.

Helyi fejlesztéshez ugyanez a `.env`-be kerül (`APP_URL=http://localhost` mellett).

---

## 2. Cégenként

### 2.1 Workspace-domain

A cég Google Workspace-domainje, például `ceg.hu`: az a domain, amely a dolgozók céges Google-címében szerepel. Személyes Gmail (`gmail.com`) nem adható meg.

> Egy céghez egy domain tartozik. Ha a cégnek több Workspace-domainje van, és a dolgozók egy része a másikat használja, ők nem tudnak belépni. Ilyenkor szólj, mert ehhez fejlesztés kell.

### 2.2 Beállítás a Skill K.E.P-ben

Superadminként (`admin.skillkep.eu`) vagy a cég disztribútor-adminjaként (`partner.skillkep.eu`): **Cégek → a cég → Cég szerkesztése**

- Belépési mód: **Google Workspace**
- Google Workspace-domain: például `ceg.hu`
- Belépési cím: például `cegnev` → `https://cegnev.skillkep.eu`

Ezután vedd fel a cég felhasználóit (tanulók, cégadminisztrátorok) **a céges Google-címükkel**. Az új felhasználók jelszót nem kapnak, csak egy e-mailt a belépési címmel.

### 2.3 Külső alkalmazások engedélyezése a cégnél

A Workspace-rendszergazda korlátozhatja, mely külső alkalmazásokba lehet Google-fiókkal belépni. Ha a dolgozók „Access blocked” / „Hozzáférés letiltva” üzenetet kapnak, a cég rendszergazdájának engedélyeznie kell a Skill K.E.P-et:

**Admin console → Security → Access and data control → API controls → Manage Third-Party App Access → Configure new app** → keresés a **Client ID** alapján (1.6) → hozzáférés: **Trusted** vagy **Limited**.

Az informatikusnak elég ennyit küldeni:

> A Skill K.E.P-be a dolgozók a céges Google-fiókjukkal lépnek be a https://cegnev.skillkep.eu címen. Az alkalmazás csak a nevet és az e-mail-címet kéri (openid, email, profile). Ha a cégnél korlátozva vannak a külső alkalmazások, kérjük, engedélyezzék ezt az OAuth klienst: `<Client ID>`.

---

## 3. Hibaelhárítás

| Mit lát a felhasználó                                                                                   | Ok és teendő                                                                                                                                                                                                                                 |
| ------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A cégszerkesztőben a Google Workspace mellett „(nincs beállítva)” áll                                   | Hiányzik a `GOOGLE_CLIENT_ID` vagy a `GOOGLE_CLIENT_SECRET`, vagy nem volt redeploy.                                                                                                                                                         |
| `Error 400: redirect_uri_mismatch`                                                                      | A kliensnél nincs pontosan `https://skillkep.eu/auth/google/callback`, vagy az `APP_URL` nem `https://skillkep.eu`.                                                                                                                          |
| `Error 401: invalid_client`, vagy a Skill K.E.P-ben: „A(z) Google Workspace bejelentkezés nem sikerült” | Hibás a Client ID vagy a secret. Az app naplójában (`docker logs skillkep-app-lovk0r-app-1`) ott a pontos hiba.                                                                                                                              |
| „Access blocked” / „Hozzáférés letiltva”                                                                | A cég Workspace-rendszergazdája korlátozza a külső alkalmazásokat: lásd 2.3.                                                                                                                                                                 |
| „Ez a Google Workspace fiók nem a(z) … szervezetéhez tartozik.”                                         | A felhasználó személyes Gmail-fiókkal vagy másik cég fiókjával lépett be, vagy rossz a cégnél megadott domain (lásd 2.1).                                                                                                                    |
| „A Google-fiók e-mail-címe nincs megerősítve.”                                                          | Ritka, a Google-fiók hibája; a cég informatikusa tudja rendezni.                                                                                                                                                                             |
| „A(z) … fiók nincs felvéve a(z) … felhasználói közé.”                                                   | Nincs ilyen e-mail-című felhasználó a cégnél. Vedd fel, vagy javítsd az e-mail-címét.                                                                                                                                                        |
| „Ehhez a felhasználóhoz már egy másik céges fiók tartozik.”                                             | A felhasználót korábban egy másik Google-fiókkal kötötte össze a rendszer. Egyenként leválasztani a felületen még nem lehet; ha a csere szándékos, a felhasználó `oauth_provider` és `oauth_subject` mezőjét kell kiüríteni az adatbázisban. |
| „A bejelentkezési kérés lejárt vagy érvénytelen.”                                                       | Tíz percnél tovább tartott a belépés, vagy a felhasználó a fő domainen kezdte. Kezdje újra a cég belépési címén.                                                                                                                             |
