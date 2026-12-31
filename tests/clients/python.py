"""Uses the official library of Google for Python, which sends files as resumable uploads.

ALMIRAH_URL=http://127.0.0.1:8000 ALMIRAH_KEY=alm_... python tests/clients/python.py
"""
import io
import os

from google.oauth2.credentials import Credentials
from googleapiclient.discovery import build
from googleapiclient.errors import HttpError
from googleapiclient.http import MediaIoBaseDownload, MediaIoBaseUpload

drive = build("drive", "v3", credentials=Credentials(os.environ["ALMIRAH_KEY"]), client_options={"api_endpoint": os.environ["ALMIRAH_URL"] + "/drive/v3/"}, static_discovery=True)
drive._resourceDesc["rootUrl"] = os.environ["ALMIRAH_URL"] + "/"  # where the library sends uploads

folder = drive.files().create(body={"name": "From Python", "mimeType": "application/vnd.google-apps.folder"}, fields="id").execute()
content = os.urandom(2_500_000)
request = drive.files().create(
    body={"name": "big.bin", "parents": [folder["id"]]},
    media_body=MediaIoBaseUpload(io.BytesIO(content), "application/octet-stream", chunksize=1024 * 1024, resumable=True),
    fields="id,size,md5Checksum",
)
done, steps = None, 0
while done is None:
    status, done = request.next_chunk()
    steps += 1
assert steps == 3 and done["size"] == str(len(content)), (steps, done)

out = io.BytesIO()
download, finished = MediaIoBaseDownload(out, drive.files().get_media(fileId=done["id"]), chunksize=1_000_000), False
while not finished:
    _, finished = download.next_chunk()
assert out.getvalue() == content

for i in range(5):
    drive.files().create(body={"name": f"n{i}.txt", "parents": [folder["id"]]}).execute()
names, page = [], drive.files().list(q=f"'{folder['id']}' in parents", pageSize=2, orderBy="name")
while page is not None:
    answer = page.execute()
    names += [f["name"] for f in answer["files"]]
    page = drive.files().list_next(page, answer)
assert names == ["big.bin", "n0.txt", "n1.txt", "n2.txt", "n3.txt", "n4.txt"], names

drive.files().update(fileId=folder["id"], body={"trashed": True}).execute()
drive.files().emptyTrash().execute()
try:
    drive.files().get(fileId=folder["id"]).execute()
    raise AssertionError("still there")
except HttpError as error:
    assert error.status_code == 404
print("Google client for Python: ok")
