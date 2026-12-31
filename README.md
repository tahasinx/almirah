# Almirah

A drive for a team, on your own server. It works the way Google Drive does, and programs written for the Google Drive API can use it: they need a new address and a key. In English and Bangla.

*Almirah* (আলমারি) is the steel cupboard that stands in nearly every home and office in Bangladesh.

![Folders, and files that stand on shelves](docs/drive.webp)

## What it does

- **Files and folders.** Drag and drop, whole folders at once, shelves or a list, selection with mouse, keys or touch, cut and paste, folder colours, stars, download as zip.
- **Uploads that survive.** Files travel in pieces. A broken connection goes on where it stopped. If a name is taken, you choose: a new version, both, or neither.
- **Sharing.** With people, who view, comment or edit, or with everybody who has the link, with a password and a last day if you like. A folder shares what is in it. Somebody without an account gets an invitation, and finds the files after signing up.
- **Versions, trash, undo.** Older versions stay for 30 days, or for good if you pin them. The trash keeps things for 30 days. Moves and deletions can be undone from the note that reports them.
- **Search inside files.** Text of PDF, Word, Excel, PowerPoint and plain files, with filters such as `type:pdf owner:me after:2026-01-01 -draft`.
- **Previews** of pictures, films, sound, PDF, Markdown, CSV and code.
- **Comments and history** beside each item.
- **For whoever runs it.** Invitations, room for each person, blocked accounts, sign-in with a code from the phone, keys for programs.

![Sharing with a password and a last day](docs/share.webp)
![Comments beside a drawing](docs/comments.webp)

| Preview | Bangla, dark |
|---|---|
| ![](docs/preview.webp) | ![](docs/bangla-dark.webp) |

## Google Drive programs work here

```python
from google.oauth2.credentials import Credentials
from googleapiclient.discovery import build

drive = build("drive", "v3", credentials=Credentials("alm_..."), static_discovery=True,
              client_options={"api_endpoint": "http://localhost:8000/drive/v3/"})
drive._resourceDesc["rootUrl"] = "http://localhost:8000/"  # the library sends uploads there
drive.files().list(q="name contains 'price' and trashed = false", fields="files(id,name,size)").execute()
```

```js
const client = new auth.OAuth2()
client.setCredentials({ access_token: 'alm_...' })
const files = drive({ version: 'v3', auth: client, rootUrl: 'http://localhost:8000/' })
```

Make the key under *Settings*, or with `php artisan almirah:key you@example.com`.

| | |
|---|---|
| `about` | get |
| `files` | list, with the query language of `q`, `orderBy`, pages and `fields`; get, download with ranges, create, update, copy, delete, emptyTrash, generateIds |
| uploads | simple, multipart and resumable |
| `permissions`, `revisions`, `comments` | list, get, create where Google has it, update, delete |
| `replies` | create |

The official libraries for Python and Node run against the server in every CI build ([tests/clients](tests/clients)). Not there: `changes`, `drives` (shared drives), `watch`, OAuth sign-in, and export of Google's own document formats, which do not exist here.

## Decisions worth knowing about

- **The same content is stored once.** Contents lie under their SHA-256. Ten people with the same film need the room of one, and a copy of a folder is made at once. In the quota of each person it counts in full, once.
- **Rights are worked out, not copied.** A share is one row at the folder. What somebody may do with an item follows from the way up to the root, in one recursive query. Moving a folder never leaves old rights behind.
- **Who owns the folder owns what is in it** and pays with their quota, whoever uploaded it. That is simpler than in Google Drive, where every file in a shared folder keeps its own owner.
- **An item you may not open does not exist.** The answer is the same as for a wrong address. The id in a link is 28 random characters.
- **Uploaded files cannot attack.** Only harmless types are shown in the browser, under a content policy that forbids scripts. Everything else is a download.
- **Codes work once**, sign-in slows down after five wrong attempts, and a changed password signs out the other browsers.

## Try it

You need [Docker](https://www.docker.com/products/docker-desktop/).

```
git clone https://github.com/tahasinx/almirah
cd almirah
docker compose up --build
```

Open http://localhost:8000. The demo is an invented furniture workshop. Sign in as `rina@almirah.test` (administrator, already filled in), or `tanvir@`, `farhana@`, `imran@almirah.test`. The password of all four is `password`.

## Run it for real

```
ALMIRAH_DEMO=false APP_URL=https://files.example.com DB_PASSWORD=... TRUSTED_PROXIES=* SESSION_SECURE_COOKIE=true docker compose up -d
```

Whoever opens the address first becomes the administrator, so do it at once. Put a proxy with HTTPS in front that allows large bodies, and let nobody reach port 8000 past it. Set the `MAIL_` values, or invitations only show up as links to pass on. Back up both volumes together: `db` and `files`.

Files can lie in S3 or something like it: `ALMIRAH_DISK=s3` and the `AWS_` settings of [.env.example](.env.example). The bucket has to allow the address of the app (CORS), because browsers then fetch files from it directly.

## Develop

Laravel 13, React 19 with Inertia, TypeScript. Needs PHP 8.3, Composer and Node 22. `pdftoppm`, `pdftotext` and `ffmpeg` are used if they are there.

```
composer setup
ALMIRAH_DEMO=true php artisan migrate:fresh --seed
php artisan serve & php artisan queue:work & npm run dev
```

```
composer test && npm test     # rules, API, language
npm run build && npm run e2e  # in the browser, on a server with the demo
```

The tests run on SQLite, MySQL and PostgreSQL, the browser tests also with files in an S3 store (MinIO).

## Limits

No editing of documents in the browser, and so no working on one at the same time. No program that keeps a folder of your computer in step, though the API is enough for one. Visitors without an account can only view, whatever the link allows. Search finds words as they are written, without word forms or text in pictures. Files are not encrypted by the app; use an encrypted disk for that.

## Licence

Copyright (c) 2026 Tahasin Islam. All rights reserved. See [LICENSE](LICENSE). Google Drive is a trademark of Google LLC. This project has nothing to do with Google.
