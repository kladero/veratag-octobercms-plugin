import { readFileSync, mkdirSync, cpSync, existsSync, rmSync, copyFileSync } from 'node:fs'
import { resolve, dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { zipDirectory, assertAdminRuntimeAssets } from './package-plugin.mjs'
const ROOT = resolve(fileURLToPath(new URL('..',import.meta.url)))
const manifest = JSON.parse(readFileSync(resolve(ROOT,'package.json'),'utf8'))
if (!/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(manifest.name) ||
    !/^\d+\.\d+\.\d+$/.test(manifest.version)) throw new Error('Public source name/version is invalid')
assertAdminRuntimeAssets(ROOT)
const runtime = ['Plugin.php','routes.php','composer.json','updates','controllers','models','src/php','assets']
const staging = resolve(ROOT,'.release-runtime')
rmSync(staging,{recursive:true,force:true})
mkdirSync(staging,{recursive:true})
for (const part of runtime) {
  if (!existsSync(resolve(ROOT,part))) throw new Error(`Missing runtime resource in public source: ${part}`)
  cpSync(resolve(ROOT,part),resolve(staging,part),{recursive:true,force:true})
}
for (const part of ['LICENSE','TRADEMARKS.md','THIRD_PARTY_NOTICES.txt']) {
  copyFileSync(resolve(ROOT,part),resolve(staging,part))
}
const script = resolve(ROOT,`dist/${manifest.name}-${manifest.version}.zip`)
const entries = zipDirectory(staging,script,'veratag')
rmSync(staging,{recursive:true,force:true})
console.log(`Public installable ZIP: ${script} (${entries.length} entries)`)
