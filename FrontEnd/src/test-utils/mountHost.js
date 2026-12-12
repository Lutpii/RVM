// Vue host renderer for behavior tests without a browser/DOM dependency.
import * as Vue from 'vue'
import {createRenderer, ssrContextKey} from 'vue'
import {parse,compileScript,compileTemplate} from '@vue/compiler-sfc'
import { readFileSync } from 'node:fs'
import SkeletonList from '@/components/SkeletonList.vue'
export function withClientRender(component, source) {
 const {descriptor}=parse(source); const script=compileScript(descriptor,{id:'test'})
 const {code,errors}=compileTemplate({source:descriptor.template.content,filename:'test.vue',id:'test',compilerOptions:{bindingMetadata:script.bindings,mode:'function',hoistStatic:false}})
 if(errors.length) throw errors[0]
 return {...component,render:new Function('Vue',code)(Vue)}
}
// Shared loading child: keep page behavior tests rendering its real busy status.
SkeletonList.render = withClientRender(SkeletonList, readFileSync(new URL('../components/SkeletonList.vue', import.meta.url), 'utf8')).render
export function mountHost(component, {props={},plugins=[],onFocus=()=>{}}={}) {
 const node=(type,text='')=>({type,tagName:type.toUpperCase(),value:'',get options(){return this.children.filter(n=>n.type==='option')},getRootNode(){return globalThis.document},addEventListener(){},removeEventListener(){},setAttribute(){},removeAttribute(){},text,children:[],props:{},style:{},parent:null,contains(target){while(target){if(target===this)return true;target=target.parent}return false},getBoundingClientRect(){return {left:12,top:100,width:300,height:56}},focus(){onFocus(this)}})
 const {createApp}=createRenderer({
  createElement:type=>node(type),createText:text=>node('#text',text),createComment:text=>node('#comment',text),
  setText:(n,text)=>n.text=text,setElementText:(n,text)=>{n.text=text;n.children=[]},
  parentNode:n=>n.parent,nextSibling:n=>n.parent?.children[n.parent.children.indexOf(n)+1]??null,
  insert(n,parent,anchor=null){if(n.parent){const i=n.parent.children.indexOf(n);if(i>=0)n.parent.children.splice(i,1)}n.parent=parent;const at=anchor?parent.children.indexOf(anchor):-1;if(at<0)parent.children.push(n);else parent.children.splice(at,0,n)},
  remove(n){const i=n.parent?.children.indexOf(n);if(i>=0)n.parent.children.splice(i,1);n.parent=null},
  patchProp:(n,key,old,value)=>{n.props[key]=value;if(key==='value')n.value=value},querySelector:()=>root,setScopeId(){},insertStaticContent(){throw new Error('Static host content unsupported')},
 })
 const root=node('root');const app=createApp(component,props); app.provide(ssrContextKey,{modules:new Set()}); for(const plugin of plugins)app.use(plugin); app.mount(root)
 const all=(n=root)=>[n,...n.children.flatMap(c=>all(c))]
 return {root,app,find:fn=>all().find(fn),all:()=>all(),text:()=>all().filter(n=>n.type!=='#comment').map(n=>n.text).join(' '),unmount:()=>app.unmount()}
}
