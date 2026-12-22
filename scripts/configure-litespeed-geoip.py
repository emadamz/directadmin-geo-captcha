#!/usr/bin/env python3
"""Safely set LiteSpeed's documented global GeoIP2 database XML block."""
import datetime
import os
import shutil
import sys
import tempfile
import xml.etree.ElementTree as ET

if len(sys.argv) != 3:
    raise SystemExit("Usage: configure-litespeed-geoip.py /path/httpd_config.xml /path/GeoLite2-Country.mmdb")
config, mmdb = map(os.path.abspath, sys.argv[1:])
if not os.path.isfile(config):
    raise SystemExit(f"LiteSpeed config not found: {config}")
if not os.path.isfile(mmdb):
    raise SystemExit(f"GeoLite2 database not found: {mmdb}")

parser = ET.XMLParser(target=ET.TreeBuilder(insert_comments=True))
tree = ET.parse(config, parser=parser)
root = tree.getroot()

ip_to_geo = root.find("ipToGeo")
if ip_to_geo is None:
    ip_to_geo = ET.Element("ipToGeo")
    # LiteSpeed documents this block as a top-level sibling before <tuning>.
    tuning = root.find("tuning")
    if tuning is not None:
        root.insert(list(root).index(tuning), ip_to_geo)
    else:
        root.append(ip_to_geo)

geoip = ip_to_geo.find("geoipDB")
if geoip is None:
    geoip = ET.SubElement(ip_to_geo, "geoipDB")

for tag, value in (("geoipDBFile", mmdb), ("geoipDBName", "COUNTRY_DB")):
    node = geoip.find(tag)
    if node is None:
        node = ET.SubElement(geoip, tag)
    node.text = value

backup = f"{config}.geo-captcha-backup-{datetime.datetime.now().strftime('%Y%m%d%H%M%S')}"
shutil.copy2(config, backup)
fd, tmp = tempfile.mkstemp(prefix=".httpd_config.", dir=os.path.dirname(config))
os.close(fd)
try:
    ET.indent(tree, space="    ")
    tree.write(tmp, encoding="UTF-8", xml_declaration=True)
    # Verify generated XML before atomically replacing the live file.
    ET.parse(tmp)
    shutil.copystat(config, tmp)
    os.replace(tmp, config)
except Exception:
    if os.path.exists(tmp):
        os.unlink(tmp)
    shutil.copy2(backup, config)
    raise
print(f"Updated LiteSpeed GeoIP2 configuration.\\nBACKUP={backup}")
