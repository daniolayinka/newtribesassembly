/** Runs the actual frontend scripts against mocked browser/network boundaries. */
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const element=()=>({hidden:false,dataset:{},textContent:'',setAttribute(){},removeAttribute(){},addEventListener(){},replaceChildren(...children){this.children=children;},querySelector(){return null;}});
const nodes=Object.fromEntries(['poster','image','status','countdown','start','message','refresh','feedback','player','controls'].map(key=>[key,element()]));
const selectors={'[data-stream-poster]':'poster','[data-stream-image]':'image','[data-stream-status]':'status','[data-stream-countdown]':'countdown','[data-stream-start]':'start','[data-stream-message]':'message','[data-stream-refresh]':'refresh','[data-stream-feedback]':'feedback','[data-stream-player]':'player','[data-stream-controls]':'controls'};
const units=Object.fromEntries(['days','hours','minutes','seconds'].map(key=>[key,element()]));
nodes.countdown.querySelector=selector=>units[selector.match(/"(.*?)"/)[1]];
const now=Date.now()/1000, event={id:7,occurrence:'7:early',state:'countdown',serverTime:now,start:now+600,end:now+1800,timezone:'UTC',title:'Early gathering',video:'',confirmed:true};
const chat=element(),root={...element(),dataset:{initial:JSON.stringify(event)},querySelector:selector=>selectors[selector]?nodes[selectors[selector]]:null};
const responses=[{...event,state:'live',video:'testLive001'},{...event,state:'waiting',confirmed:false},{...event,state:'waiting'}, {...event,state:'waiting'}, {...event,state:'live',video:'testLive002'}, {...event,state:'ended'}];
let visibility;
vm.runInNewContext(fs.readFileSync('assets/streams.js','utf8'),{
 document:{querySelector:()=>root,querySelectorAll:()=>[chat],createElement:element,hidden:false,addEventListener:(name,callback)=>{if(name==='visibilitychange')visibility=callback;}},
 window:{dispatchEvent(){}},CustomEvent:function(){},performance:{now:()=>0},Date,Intl,
 fetch:async()=>({ok:true,json:async()=>responses.shift()}),setTimeout(){},clearTimeout(){},setInterval(){}
});
const flush=()=>new Promise(resolve=>setImmediate(resolve));
(async()=>{
 assert.equal(root.dataset.streamState,'countdown');assert.equal(nodes.player.hidden,true);
 assert.equal(nodes.message.hidden,true);assert.equal(nodes.status.textContent,'Scheduled Stream');
 await flush();
 assert.equal(root.dataset.streamState,'live');assert.equal(nodes.countdown.hidden,true);assert.equal(nodes.player.hidden,false);assert.equal(nodes.controls.hidden,true);assert.equal(chat.hidden,false);assert.equal(nodes.player.children[0].allowFullscreen,true);
 console.log('PASS Confirmed early live state hides countdown and starts the embedded player with chat/fullscreen available');
 const frame=nodes.player.children[0];visibility();await flush();
 assert.equal(root.dataset.streamState,'live');assert.equal(nodes.player.children[0],frame);
 console.log('PASS Temporary API failure does not interrupt an early live player');
 visibility();await flush();assert.equal(root.dataset.streamState,'waiting');assert.equal(nodes.player.hidden,true);assert.equal(nodes.controls.hidden,false);
 assert.deepEqual(Object.values(units).map(unit=>unit.textContent),['00','00','00','00']);
 assert.equal(nodes.status.textContent,'Broadcast interrupted');assert.equal(nodes.message.hidden,false);
 assert.match(nodes.message.textContent,/checking for the next live stream/);assert.equal(nodes.refresh.hidden,false);
 console.log('PASS Early interruption shows visible recovery guidance and refresh with a zero counter');
 visibility();await flush();assert.equal(nodes.status.textContent,'Broadcast interrupted');
 console.log('PASS Repeated waiting checks preserve the interruption message');
 visibility();await flush();assert.equal(root.dataset.streamState,'live');assert.equal(nodes.controls.hidden,true);assert.equal(nodes.player.children[0].src.includes('testLive002'),true);
 console.log('PASS Replacement broadcast resumes playback and hides interruption controls');
 visibility();await flush();assert.equal(nodes.status.textContent,'This gathering has ended.');assert.equal(nodes.refresh.hidden,true);assert.doesNotMatch(nodes.message.textContent,/checking for the next/);
 console.log('PASS Event end removes interruption guidance and refresh');
 const status={...element(),dataset:{eventId:'7',start:String(event.start),end:String(event.end),occurrence:event.occurrence}};
 vm.runInNewContext(fs.readFileSync('assets/platform.js','utf8'),{
  document:{querySelector:selector=>selector==='[data-event-status]'?status:null,querySelectorAll:()=>[],hidden:false},window:{addEventListener(){}},setInterval(){},fetch:async()=>({ok:true,json:async()=>({...event,state:'live'})}),Intl,Date
 });
 await flush();assert.equal(status.textContent,'Live now');
 console.log('PASS Event detail status says Live now even before the advertised start');
})().catch(error=>{console.error(error);process.exitCode=1;});
