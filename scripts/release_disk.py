#!/usr/bin/env python3
"""Measure digest-pinned images on the runner and budget missing layers on EC2."""
import gzip
import json
import re
import subprocess
import sys
import tarfile
import zlib
from pathlib import Path

MIB = 1024 * 1024
DIGEST = re.compile(r"sha256:[0-9a-f]{64}")


def docker_json(*args):
    return json.loads(subprocess.check_output(["docker", *args]))


def archive_sizes(image_id):
    # Read a pipe, so the runner doesn't need a second copy of its images on disk.
    sizes = {}
    manifest = None
    with subprocess.Popen(["docker", "image", "save", image_id], stdout=subprocess.PIPE) as process:
        with tarfile.open(fileobj=process.stdout, mode="r|") as archive:
            for entry in archive:
                name = entry.name.removeprefix("./")
                if not entry.isfile():
                    continue
                if name == "manifest.json":
                    manifest = json.load(archive.extractfile(entry))
                if not (name.startswith("blobs/sha256/") or name.endswith("/layer.tar")):
                    continue
                stream = archive.extractfile(entry)
                header = stream.read(4)
                if header.startswith(b"\x1f\x8b"):
                    decoder = zlib.decompressobj(wbits=31)
                    size = len(decoder.decompress(header))
                    while chunk := stream.read(64 * 1024):
                        size += len(decoder.decompress(chunk))
                    if not decoder.eof or decoder.unused_data:
                        raise ValueError("Unexpected gzip layer encoding")
                    sizes[name] = size
                elif header == b"\x28\xb5\x2f\xfd":
                    raise ValueError("Zstandard layer measurement is unsupported")
                else:
                    sizes[name] = entry.size
        while process.stdout.read(64 * 1024):
            pass
        if process.wait():
            raise ValueError("Docker image export failed")
    if not manifest or len(manifest) != 1:
        raise ValueError("Expected a single platform image in Docker export")
    return [sizes[name.removeprefix("./")] for name in manifest[0]["Layers"]]


def measure(ref):
    raw = docker_json("buildx", "imagetools", "inspect", "--raw", ref)
    if "manifests" in raw:
        platform = [item["digest"] for item in raw["manifests"]
                    if item.get("platform", {}).get("os") == "linux"
                    and item.get("platform", {}).get("architecture") == "amd64"]
        if len(platform) != 1:
            raise ValueError("Expected a single linux/amd64 manifest")
        raw = docker_json("buildx", "imagetools", "inspect", "--raw",
                          ref.split("@", 1)[0] + "@" + platform[0])
    subprocess.run(["docker", "pull", "--platform", "linux/amd64", ref],
                   stdout=sys.stderr, check=True)
    (image,) = docker_json("image", "inspect", ref)
    sizes = archive_sizes(image["Id"])
    layers = list(zip(image["RootFS"]["Layers"], raw["layers"], sizes, strict=True))
    if not layers:
        raise ValueError("Empty image layer list")
    return [[diff, blob["digest"], blob["size"], size] for diff, blob, size in layers]


def requirements(measurements, refs, local_chains):
    # A diff ID alone isn't sufficient for an unpacked snapshot. The entire
    # ancestor chain must match. Compressed blobs deduplicate by registry digest.
    known = {tuple(chain[:end]) for chain in local_chains for end in range(1, len(chain) + 1)}
    unpacked, compressed = {}, {}
    for ref in set(refs):
        if not measurements.get(ref):
            raise ValueError("Missing measurements for a selected immutable image")
        chain = ()
        for diff, blob, download, size in measurements[ref]:
            if not DIGEST.fullmatch(diff) or not DIGEST.fullmatch(blob) or not (
                type(download) is int and type(size) is int and 0 < download and 0 < size
            ):
                raise ValueError("Invalid image layer measurements")
            chain += (diff,)
            if chain not in known:
                unpacked[chain] = max(size, unpacked.get(chain, 0))
                compressed[blob] = max(download, compressed.get(blob, 0))
    return sum(compressed.values()), sum(unpacked.values())


def load(path):
    with gzip.open(path, "rt", encoding="utf-8") as stream:
        return json.load(stream)


def main():
    mode, path, *refs = sys.argv[1:]
    if mode == "measure":
        data = {ref: measure(ref) for ref in refs}
        Path(path).write_bytes(gzip.compress(json.dumps(data, separators=(",", ":")).encode(), mtime=0))
        print("| Image | Registry layer data | Unpacked layer tar data |")
        print("| --- | ---: | ---: |")
        for ref, layers in data.items():
            name = ref.split("/")[-1].split(":")[0]
            print(f"| {name} | {sum(layer[2] for layer in layers) / MIB:.1f} MiB "
                  f"| {sum(layer[3] for layer in layers) / MIB:.1f} MiB |")
    elif mode == "budget":
        ids = subprocess.check_output(["docker", "image", "ls", "-aq", "--no-trunc"],
                                      text=True).split()
        chains = [image["RootFS"]["Layers"] or [] for image in
                  docker_json("image", "inspect", *sorted(set(ids)))] if ids else []
        compressed, unpacked = requirements(load(path), refs, chains)
        print(f"Missing layers: {compressed / MIB:.1f} MiB compressed + "
              f"{unpacked / MIB:.1f} MiB unpacked", file=sys.stderr)
        print((compressed + unpacked + MIB - 1) // MIB + 2048)
    else:
        raise ValueError("Unknown release disk command")


if __name__ == "__main__":
    main()
