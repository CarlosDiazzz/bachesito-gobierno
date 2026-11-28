const COLORS = {
  primary: 'FF691332',
  gold: 'FFBC955C',
  ink: 'FF1F2937',
  muted: 'FF64748B',
  border: 'FFE2E8F0',
}

function tableName(name, index) {
  const safe = String(name).normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-zA-Z0-9]/g, '')
  return `Tabla${safe || 'Datos'}${index + 1}`
}

function styleTitle(cell, size = 18) {
  cell.font = { name: 'Aptos Display', size, bold: true, color: { argb: COLORS.primary } }
  cell.alignment = { vertical: 'middle' }
}

function styleHeader(row, centered = false) {
  row.height = 24
  row.eachCell(cell => {
    cell.font = { name: 'Aptos', size: 10, bold: true, color: { argb: 'FFFFFFFF' } }
    cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORS.primary } }
    cell.alignment = { vertical: 'middle', horizontal: centered ? 'center' : 'left', wrapText: true }
    cell.border = {
      top: { style: 'thin', color: { argb: COLORS.gold } },
      bottom: { style: 'thin', color: { argb: COLORS.gold } },
      left: { style: 'thin', color: { argb: COLORS.border } },
      right: { style: 'thin', color: { argb: COLORS.border } },
    }
  })
}

function styleBody(row, centered = false) {
  row.eachCell(cell => {
    cell.font = { name: 'Aptos', size: 10, color: { argb: COLORS.ink } }
    cell.alignment = { vertical: 'middle', horizontal: centered ? 'center' : 'left', wrapText: true }
    cell.border = {
      top: { style: 'thin', color: { argb: COLORS.border } },
      bottom: { style: 'thin', color: { argb: COLORS.border } },
      left: { style: 'thin', color: { argb: COLORS.border } },
      right: { style: 'thin', color: { argb: COLORS.border } },
    }
  })
}

function addSummarySheet(workbook, summary) {
  const worksheet = workbook.addWorksheet(summary.name || 'Resumen')
  worksheet.views = [{ showGridLines: false }]
  worksheet.getColumn(1).width = 30
  worksheet.getColumn(2).width = 58
  worksheet.getColumn(3).width = 22
  worksheet.getColumn(4).width = 22
  worksheet.getColumn(5).width = 22

  worksheet.mergeCells('A1:E1')
  worksheet.getCell('A1').value = summary.title
  styleTitle(worksheet.getCell('A1'), 20)
  worksheet.getRow(1).height = 32

  worksheet.mergeCells('A2:E2')
  worksheet.getCell('A2').value = summary.subtitle || 'Exportación generada desde BachesITO'
  worksheet.getCell('A2').font = { name: 'Aptos', size: 11, italic: true, color: { argb: COLORS.muted } }

  worksheet.getCell('A4').value = 'Contexto de la exportación'
  worksheet.getCell('A4').font = { name: 'Aptos', size: 12, bold: true, color: { argb: COLORS.primary } }

  let rowNumber = 5
  for (const item of summary.metadata || []) {
    worksheet.getCell(`A${rowNumber}`).value = item.label
    worksheet.getCell(`A${rowNumber}`).font = { name: 'Aptos', size: 10, bold: true, color: { argb: COLORS.muted } }
    worksheet.getCell(`B${rowNumber}`).value = item.value ?? '—'
    worksheet.getCell(`B${rowNumber}`).font = { name: 'Aptos', size: 10, color: { argb: COLORS.ink } }
    rowNumber += 1
  }

  rowNumber += 1
  worksheet.getCell(`A${rowNumber}`).value = 'Indicadores'
  worksheet.getCell(`A${rowNumber}`).font = { name: 'Aptos', size: 12, bold: true, color: { argb: COLORS.primary } }
  rowNumber += 1
  worksheet.getRow(rowNumber).values = ['Indicador', 'Valor', 'Descripción']
  styleHeader(worksheet.getRow(rowNumber))
  for (const item of summary.metrics || []) {
    rowNumber += 1
    worksheet.getRow(rowNumber).values = [item.label, item.value ?? '—', item.description || '']
    styleBody(worksheet.getRow(rowNumber))
    worksheet.getCell(`B${rowNumber}`).font = { name: 'Aptos', size: 11, bold: true, color: { argb: COLORS.primary } }
  }

  if (summary.highlights?.length) {
    rowNumber += 2
    worksheet.getCell(`A${rowNumber}`).value = summary.highlightsTitle || 'Primeros registros del resultado'
    worksheet.getCell(`A${rowNumber}`).font = { name: 'Aptos', size: 12, bold: true, color: { argb: COLORS.primary } }
    rowNumber += 1
    const keys = Object.keys(summary.highlights[0])
    worksheet.getRow(rowNumber).values = keys
    styleHeader(worksheet.getRow(rowNumber), true)
    summary.highlights.forEach(item => {
      rowNumber += 1
      worksheet.getRow(rowNumber).values = keys.map(key => item[key])
      worksheet.getRow(rowNumber).height = 24
      styleBody(worksheet.getRow(rowNumber), true)
    })
    const highlightWidths = [14, 26, 34, 18, 22]
    keys.forEach((_, index) => {
      worksheet.getColumn(index + 1).width = Math.max(worksheet.getColumn(index + 1).width || 0, highlightWidths[index] || 18)
    })
  }

  if (summary.notes?.length) {
    rowNumber += 2
    worksheet.getCell(`A${rowNumber}`).value = 'Notas'
    worksheet.getCell(`A${rowNumber}`).font = { name: 'Aptos', size: 12, bold: true, color: { argb: COLORS.primary } }
    summary.notes.forEach(note => {
      rowNumber += 1
      worksheet.mergeCells(`A${rowNumber}:E${rowNumber}`)
      worksheet.getCell(`A${rowNumber}`).value = note
      worksheet.getCell(`A${rowNumber}`).font = { name: 'Aptos', size: 10, color: { argb: COLORS.muted } }
      worksheet.getCell(`A${rowNumber}`).alignment = { wrapText: true, vertical: 'top' }
    })
  }

  return worksheet
}

function addDataSheet(workbook, sheet, index) {
  const worksheet = workbook.addWorksheet(sheet.name)
  worksheet.views = [{ state: 'frozen', ySplit: 4, showGridLines: false }]
  const columnCount = sheet.columns.length

  worksheet.mergeCells(1, 1, 1, columnCount)
  worksheet.getCell('A1').value = sheet.title || sheet.name
  styleTitle(worksheet.getCell('A1'), 18)
  worksheet.getRow(1).height = 30

  worksheet.mergeCells(2, 1, 2, columnCount)
  worksheet.getCell('A2').value = sheet.subtitle || 'Usa los filtros de la tabla para explorar los datos.'
  worksheet.getCell('A2').font = { name: 'Aptos', size: 10, color: { argb: COLORS.muted } }
  worksheet.getCell('A2').alignment = { wrapText: true }

  if (sheet.note) {
    worksheet.mergeCells(3, 1, 3, columnCount)
    worksheet.getCell('A3').value = sheet.note
    worksheet.getCell('A3').font = { name: 'Aptos', size: 10, italic: true, color: { argb: COLORS.muted } }
    worksheet.getCell('A3').alignment = { wrapText: true }
  }

  sheet.columns.forEach((column, columnIndex) => {
    const excelColumn = worksheet.getColumn(columnIndex + 1)
    excelColumn.width = column.width || 16
    if (column.numberFormat) excelColumn.numFmt = column.numberFormat
  })

  const rows = (sheet.rows || []).map(item => sheet.columns.map(column => item[column.key] ?? null))
  worksheet.addTable({
    name: tableName(sheet.name, index),
    ref: 'A4',
    headerRow: true,
    totalsRow: false,
    style: { theme: 'TableStyleMedium2', showRowStripes: true, showFirstColumn: false },
    columns: sheet.columns.map(column => ({ name: column.header })),
    rows,
  })

  styleHeader(worksheet.getRow(4))
  sheet.columns.forEach((column, columnIndex) => {
    if (column.numberFormat) {
      for (let rowNumber = 5; rowNumber <= rows.length + 4; rowNumber += 1) {
        worksheet.getCell(rowNumber, columnIndex + 1).numFmt = column.numberFormat
      }
    }
  })

  rows.forEach((_, rowIndex) => {
    const excelRow = worksheet.getRow(rowIndex + 5)
    styleBody(excelRow)
    if (sheet.rowStyle) sheet.rowStyle(excelRow, sheet.rows[rowIndex])
  })

  return worksheet
}

export async function descargarLibroExcel({ filename, summary, sheets }) {
  // ExcelJS sólo se descarga cuando el usuario solicita una exportación.
  // Esto evita aumentar el bundle inicial de la aplicación.
  const { default: ExcelJS } = await import('exceljs')
  const workbook = new ExcelJS.Workbook()
  workbook.creator = 'BachesITO'
  workbook.created = new Date()
  workbook.modified = new Date()
  workbook.properties = { title: summary.title, subject: 'Reportes de baches' }

  addSummarySheet(workbook, summary)
  sheets.forEach((sheet, index) => addDataSheet(workbook, sheet, index))

  const buffer = await workbook.xlsx.writeBuffer()
  const blob = new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' })
  const url = URL.createObjectURL(blob)
  const anchor = document.createElement('a')
  anchor.href = url
  anchor.download = filename
  anchor.click()
  URL.revokeObjectURL(url)
}
