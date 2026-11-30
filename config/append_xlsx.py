import base64
import json
import os
import re
import sys
import tempfile
from pathlib import Path

from openpyxl import load_workbook


def append(data):
    path = Path(data["path"])
    workbook = load_workbook(path, read_only="prefix" in data, data_only="prefix" in data)
    try:
        sheet = workbook[data["sheet"]] if data["sheet"] else workbook.worksheets[0]
        fields = data.get("fields", {})
        columns = {re.sub("[^a-z0-9]", "", str(cell.value).lower()): cell.column
                   for cell in sheet[1] if cell.value}
        id_column = columns.get("guideno") or columns.get("guideid")
        if "prefix" in data:
            if not id_column:
                raise ValueError("Worksheet needs a Guide No or Guide ID header.")
            maximum = 0
            pattern = re.compile(re.escape(data["prefix"]) + r"-([0-9]+)")
            for (value,) in sheet.iter_rows(min_row=2, min_col=id_column, max_col=id_column, values_only=True):
                match = pattern.fullmatch("".join(str(value).upper().split()))
                if match:
                    maximum = max(maximum, int(match[1]))
            print(maximum)
            return
        if not id_column or "namewithinitials" not in columns:
            raise ValueError("Worksheet needs Guide No and Name with Initials headers.")
        for row in sheet.iter_rows(min_row=2, min_col=id_column, max_col=id_column, values_only=True):
            if str(row[0]).strip().upper() == fields["guideno"]:
                return
        next_row = sheet.max_row + 1
        for key, column in columns.items():
            if fields.get(key):
                cell = sheet.cell(next_row, column, fields[key])
                cell.data_type = "s"
        with tempfile.NamedTemporaryFile(dir=path.parent, suffix=".xlsx", delete=False) as temp:
            temp_path = temp.name
        try:
            workbook.save(temp_path)
            os.replace(temp_path, path)
        finally:
            if os.path.exists(temp_path):
                os.unlink(temp_path)
    finally:
        workbook.close()


try:
    append(json.loads(base64.b64decode(sys.stdin.read())))
except Exception as exc:
    sys.exit(str(exc))
