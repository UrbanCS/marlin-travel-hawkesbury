const version='hawkesbury-1-3'
const files=['./','app.js?v=1.2','common.js','style.css?v=1.3','icons.svg','font.woff2','italic.woff2','manifest.webmanifest','points.js','points.css','img/logo.svg','img/hero.webp','img/beach.webp','img/cruise.webp','img/greece.webp','img/resort.webp','img/icon-64.png','img/icon-180.png','img/icon-192.png','img/icon-512.png']
const root=self.registration.scope
const assets=files.map(f=>new URL(f,root).href)
self.addEventListener('install',e=>e.waitUntil(caches.open(version).then(c=>c.addAll(files)).then(()=>self.skipWaiting())))
self.addEventListener('activate',e=>e.waitUntil((async()=>{
 for(const key of await caches.keys())if(key.startsWith('hawkesbury-')&&key!==version)await caches.delete(key)
 await self.clients.claim()
})()))
self.addEventListener('fetch',e=>{
 if(e.request.method!=='GET'||!assets.includes(e.request.url))return
 e.respondWith((async()=>{
 const cache=await caches.open(version)
 const cached=await cache.match(e.request)
 if(cached&&e.request.mode!=='navigate')return cached
 try{const res=await fetch(e.request);if(res.ok)await cache.put(e.request,res.clone());return res.ok||!cached?res:cached}
 catch{return cached||Response.error()}
 })())
})
self.addEventListener('push',event=>{
 let p={}
 try{p=event.data.json()}catch{}
 event.waitUntil(self.registration.showNotification(p.title||'Marlin Travel Hawkesbury',{body:p.body||'Découvrez les nouvelles de votre agence.',icon:'img/icon-192.png',badge:'img/icon-64.png',tag:'offre-'+p.id,data:{id:Number(p.id)||''}}))
})
self.addEventListener('notificationclick',event=>{
 event.notification.close()
 const url=root+'#promotions/'+event.notification.data.id
 event.waitUntil((async()=>{
 const windows=await clients.matchAll({type:'window',includeUncontrolled:true})
 for(const w of windows)if(w.url.split('#')[0]===root&&'navigate' in w){try{await w.navigate(url);return await w.focus()}catch{}}
 return clients.openWindow(url)
 })())
})
