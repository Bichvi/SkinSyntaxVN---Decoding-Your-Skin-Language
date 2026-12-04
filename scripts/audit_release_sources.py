#!/usr/bin/env python3
"""Read public OCI COPY layers and compare source hashes, without running images."""
import argparse
import fnmatch
import hashlib
import io
import json
from pathlib import Path
import subprocess
import tarfile
import urllib.parse
import urllib.request


def read(url, token=None, limit=512 * 1024 * 1024):
    headers = {"Accept": "application/vnd.oci.image.index.v1+json, application/vnd.oci.image.manifest.v1+json"}
    if token:
        headers["Authorization"] = "Bearer " + token
    with urllib.request.urlopen(urllib.request.Request(url, headers=headers), timeout=120) as response:
        value = response.read(limit + 1)
    if len(value) > limit:
        raise ValueError("Source audit download exceeds budget")
    return value


def target(path, image):
    if image == "php":
        if path.startswith("backend/"):
            return "var/www/html/" + path.removeprefix("backend/")
        if path.startswith("frontend/"):
            return "var/www/frontend/" + path.removeprefix("frontend/")
    if image == "web":
        if path.startswith("frontend/public/"):
            return "var/www/html/public/" + path.removeprefix("frontend/public/")
        if path == "nginx/nginx.conf":
            return "etc/nginx/nginx.conf"
        if path.startswith("nginx/proxy.d/"):
            return "etc/" + path
    return None


def inspect(image, revision, paths):
    repository = "bichvi/skinsyntax-" + image
    token = json.loads(read("https://ghcr.io/token?" + urllib.parse.urlencode({
        "service": "ghcr.io", "scope": f"repository:{repository}:pull"
    }), limit=1024 * 1024))["token"]
    prefix = "https://ghcr.io/v2/" + repository
    raw = read(prefix + "/manifests/sha-" + revision, token)
    index_digest = "sha256:" + hashlib.sha256(raw).hexdigest()
    manifest = json.loads(raw)
    if "manifests" in manifest:
        (selected,) = [item for item in manifest["manifests"]
                       if item.get("platform", {}).get("architecture") == "amd64"
                       and item.get("platform", {}).get("os") == "linux"]
        raw = read(prefix + "/manifests/" + selected["digest"], token)
        if "sha256:" + hashlib.sha256(raw).hexdigest() != selected["digest"]:
            raise ValueError("Platform manifest digest mismatch")
        manifest = json.loads(raw)
    config_blob = read(prefix + "/blobs/" + manifest["config"]["digest"], token)
    if "sha256:" + hashlib.sha256(config_blob).hexdigest() != manifest["config"]["digest"]:
        raise ValueError("Image config digest mismatch")
    config = json.loads(config_blob)
    if config.get("config", {}).get("Labels", {}).get("org.opencontainers.image.revision") != revision:
        raise ValueError("Image revision label mismatch")
    history = [entry for entry in config["history"] if not entry.get("empty_layer")]
    if len(history) != len(manifest["layers"]):
        raise ValueError("Ambiguous image history")
    wanted = {target(path, image): path for path in paths if target(path, image)}
    hashes = {path: None for path in wanted.values()}
    layers = []
    for entry, layer in zip(history, manifest["layers"], strict=True):
        instruction = entry.get("created_by", "")
        if not any("COPY " + source in instruction for source in ("backend/", "frontend/", "nginx/")):
            continue
        blob = read(prefix + "/blobs/" + layer["digest"], token)
        if "sha256:" + hashlib.sha256(blob).hexdigest() != layer["digest"]:
            raise ValueError("Source layer digest mismatch")
        layers.append({"digest": layer["digest"], "compressed_bytes": len(blob), "instruction": instruction})
        unpacked = 0
        with tarfile.open(fileobj=io.BytesIO(blob), mode="r|*") as archive:
            for member in archive:
                unpacked += max(0, member.size)
                if unpacked > 2 * 1024 ** 3:
                    raise ValueError("Source layer extraction budget exceeded")
                name = member.name.removeprefix("./").lstrip("/")
                parent, _, filename = name.rpartition("/")
                if filename == ".wh..wh..opq":
                    for key in wanted:
                        if key.startswith(parent + "/"):
                            hashes[wanted[key]] = None
                elif filename.startswith(".wh."):
                    removed = parent + "/" + filename[4:]
                    for key in wanted:
                        if key == removed or key.startswith(removed + "/"):
                            hashes[wanted[key]] = None
                elif name in wanted:
                    if not member.isfile():
                        raise ValueError("Source path is not a regular image file")
                    hashes[wanted[name]] = hashlib.sha256(archive.extractfile(member).read()).hexdigest()
    return {"image": repository, "index_digest": index_digest, "source_layers": layers, "hashes": hashes}


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("inventory", type=Path)
    parser.add_argument("output", type=Path)
    parser.add_argument("--reuse", action="store_true", help="Reclassify previously downloaded, digest-checked evidence")
    args = parser.parse_args()
    inventory = json.loads(args.inventory.read_text())
    paths = [row["path"] for row in inventory["paths"]]
    images = json.loads(args.output.read_text())["images"] if args.reuse else {
        image: inspect(image, inventory["release"], paths) for image in ("php", "web")}
    ignore = subprocess.check_output(["git", "show", inventory["release"] + ":.dockerignore"],
                                     text=True).splitlines()
    directory_excludes = [line.strip() + "*" for line in ignore
                          if line.strip().endswith("/") and not line.startswith(("#", "!"))]
    mismatches = []
    excluded = []
    for row in inventory["paths"]:
        row["image_checks"] = {}
        for name, evidence in images.items():
            if target(row["path"], name):
                actual = evidence["hashes"][row["path"]]
                row["image_checks"][name] = actual
                if actual != row["release_sha256"]:
                    rules = [rule for rule in directory_excludes if fnmatch.fnmatchcase(row["path"], rule)]
                    if actual is None and rules:
                        excluded.append({"path": row["path"], "image": name, "rules": rules})
                    else:
                        mismatches.append(row["path"] + ":" + name)
    result = {"inventory": inventory, "images": images, "expected_build_exclusions": excluded,
              "image_vs_git_mismatches": mismatches}
    args.output.write_text(json.dumps(result, indent=2) + "\n", encoding="utf-8")
    print(f"Audited {len(paths)} paths; image/source mismatches: {len(mismatches)}")
    if mismatches:
        raise SystemExit(1)


if __name__ == "__main__":
    main()
