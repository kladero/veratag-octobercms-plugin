import { readdirSync, readFileSync, lstatSync, mkdirSync, writeFileSync } from 'node:fs'
import { dirname, join, relative, resolve, sep, extname } from 'node:path'

const textExtensions = new Set(['.php','.json','.yaml','.yml','.md','.txt','.css','.js','.mjs','.html','.xml','.svg','.ts','.tsx','.d.ts'])
const crcTable = Array.from({ length: 256 }, (_, index) => {
  let crc = index
  for (let i = 0; i < 8; i++) crc = (crc & 1) ? (0xedb88320 ^ (crc >>> 1)) : (crc >>> 1)
  return crc >>> 0
})
export function crc32(input) {
  let crc = 0xffffffff
  for (const byte of input) crc = crcTable[(crc ^ byte) & 255] ^ (crc >>> 8)
  return (crc ^ 0xffffffff) >>> 0
}
export function walk(source, base = source, ignore = []) {
  const files = []
  for (const item of readdirSync(source, { withFileTypes: true })) {
    const path = join(source, item.name)
    const name = relative(base, path).split(sep).join('/')
    if (ignore.some(prefix => name === prefix || name.startsWith(prefix + '/'))) continue
    if (item.isSymbolicLink() || lstatSync(path).isSymbolicLink()) throw new Error(`Symlink in package: ${path}`)
    if (item.isDirectory()) files.push(...walk(path, base, ignore))
    else if (item.isFile()) files.push(relative(base, path).split(sep).join('/'))
    else throw new Error(`Unsupported package entry: ${path}`)
  }
  return files.sort()
}
export function zipDirectory(source, destination, prefix = '') {
  const entries = walk(source)
  const local = []
  const central = []
  let offset = 0
  for (const name of entries) {
    const filename = (prefix ? `${prefix}/` : '') + name
    if (/\\|(^\/)|(^|\/)\.\.?($|\/)/.test(filename)) throw new Error(`Unsafe ZIP entry: ${filename}`)
    const filenameBytes = Buffer.from(filename, 'utf8')
    let bytes = readFileSync(join(source, name))
    if (textExtensions.has(extname(name))) bytes = Buffer.from(bytes.toString('utf8').replace(/\r\n/g, '\n'))
    const crc = crc32(bytes)
    const localHeader = Buffer.alloc(30)
    localHeader.writeUInt32LE(0x04034b50, 0)
    localHeader.writeUInt16LE(20, 4)
    localHeader.writeUInt16LE(0x800, 6)
    localHeader.writeUInt16LE(0, 8)
    localHeader.writeUInt16LE(0, 10)
    localHeader.writeUInt16LE(0x5021, 12) // 2020-01-01 00:00:00
    localHeader.writeUInt32LE(crc, 14)
    localHeader.writeUInt32LE(bytes.length, 18)
    localHeader.writeUInt32LE(bytes.length, 22)
    localHeader.writeUInt16LE(filenameBytes.length, 26)
    local.push(localHeader, filenameBytes, bytes)
    const header = Buffer.alloc(46)
    header.writeUInt32LE(0x02014b50, 0)
    header.writeUInt16LE(20, 4)
    header.writeUInt16LE(20, 6)
    header.writeUInt16LE(0x800, 8)
    header.writeUInt16LE(0, 10)
    header.writeUInt16LE(0, 12)
    header.writeUInt16LE(0x5021, 14)
    header.writeUInt32LE(crc, 16)
    header.writeUInt32LE(bytes.length, 20)
    header.writeUInt32LE(bytes.length, 24)
    header.writeUInt16LE(filenameBytes.length, 28)
    header.writeUInt32LE(0, 38)
    header.writeUInt32LE(offset, 42)
    central.push(header, filenameBytes)
    offset += localHeader.length + filenameBytes.length + bytes.length
  }
  if (entries.length > 65535) throw new Error('Too many ZIP entries')
  const directory = Buffer.concat(central)
  const footer = Buffer.alloc(22)
  footer.writeUInt32LE(0x06054b50, 0)
  footer.writeUInt16LE(entries.length, 8)
  footer.writeUInt16LE(entries.length, 10)
  footer.writeUInt32LE(directory.length, 12)
  footer.writeUInt32LE(offset, 16)
  mkdirSync(dirname(destination), { recursive: true })
  writeFileSync(destination, Buffer.concat([...local, directory, footer]))
  return entries.map((name) => (prefix ? `${prefix}/` : '') + name)
}
export function centralEntries(zipFile) {
  const data = readFileSync(zipFile)
  const end = data.lastIndexOf(Buffer.from([0x50,0x4b,0x05,0x06]))
  if (end === -1 || end + 22 > data.length) throw new Error('Invalid ZIP central directory')
  let offset = data.readUInt32LE(end + 16)
  const count = data.readUInt16LE(end + 10)
  const result = new Map()
  for (let i = 0; i < count; i++) {
    if (data.readUInt32LE(offset) !== 0x02014b50) throw new Error('Invalid ZIP entry')
    const length = data.readUInt16LE(offset+28)
    const extras = data.readUInt16LE(offset+30)
    const comment = data.readUInt16LE(offset+32)
    const name = data.subarray(offset+46, offset+46+length).toString('utf8')
    result.set(name, data.readUInt32LE(offset+16))
    offset += 46 + length + extras + comment
  }
  return result
}

/** Verify that the backend controller can actually load both compiled entrypoints. */
export function assertAdminRuntimeAssets(root) {
  const directory = join(root, 'assets/admin')
  const expected = ['veratag-admin-ui.css', 'veratag-admin-ui.js']
  let actual
  try {
    actual = walk(directory).filter(name => /\.(?:css|js)$/i.test(name)).sort()
  } catch (error) {
    throw new Error(`Compiled October administrator assets are missing at ${directory}: ${error instanceof Error ? error.message : String(error)}`)
  }
  if (actual.length !== expected.length || actual.some((name, i) => name !== expected[i])) {
    throw new Error(`October administrator must ship exactly ${expected.join(', ')}; found ${actual.join(', ') || 'none'}`)
  }
  for (const name of expected) {
    if (readFileSync(join(directory, name)).length === 0) throw new Error(`Empty administrator asset: ${name}`)
  }
}
