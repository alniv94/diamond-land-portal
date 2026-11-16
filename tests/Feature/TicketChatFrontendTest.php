<?php

namespace Tests\Feature;

use Symfony\Component\Process\Process;
use Tests\TestCase;

class TicketChatFrontendTest extends TestCase
{
    public function test_chat_subscriptions_refresh_on_replies_and_reconnects_and_disconnect_on_cleanup(): void
    {
        $this->runScript(<<<'JS'
        const clients = [], handlers = new Map(), cleanups = []
        let refreshes = 0
        class Pusher {
          constructor(key, options) {this.key = key; this.options = options; clients.push(this)}
          subscribe(name) {
            this.channelName = name
            return {bind: (event, callback) => handlers.set(event, callback),
              unbind: (event, callback) => {assert.equal(handlers.get(event), callback); handlers.delete(event)}}
          }
          unsubscribe(name) {this.unsubscribed = name}
          disconnect() {this.disconnected = true}
        }
        globalThis.document = {querySelector: () => ({content: 'csrf-token'})}
        let key = 'public-key'
        const {useTicketChat} = evaluate('resources/js/hooks/use-ticket-chat.ts', {
          react: {useRef: value => ({current: value}), useEffect: effect => cleanups.push(effect())},
          '@inertiajs/react': {usePage: () => ({props: {realtime: {key, cluster: 'ap1'}}})},
          'pusher-js': Pusher,
        })

        useTicketChat(7, () => {refreshes++})
        const client = clients[0]
        assert.equal(client.key, 'public-key')
        assert.equal(client.channelName, 'private-ticket.7.public')
        assert.equal(client.options.forceTLS, true)
        assert.equal(client.options.channelAuthorization.endpoint, '/broadcasting/auth')
        assert.equal(client.options.channelAuthorization.headersProvider()['X-CSRF-TOKEN'], 'csrf-token')
        handlers.get('new-reply')()
        handlers.get('pusher:subscription_succeeded')()
        assert.equal(refreshes, 2)
        cleanups.find(cleanup => typeof cleanup === 'function')()
        assert.equal(handlers.size, 0)
        assert.equal(client.unsubscribed, 'private-ticket.7.public')
        assert.equal(client.disconnected, true)
        key = null
        useTicketChat(8, () => {})
        assert.equal(clients.length, 1)
        JS);
    }

    public function test_realtime_refresh_preserves_drafts_and_leaves_earlier_message_pages_in_place(): void
    {
        $this->runScript(<<<'JS'
        const chat = createThread()
        chat.batches.push({replies: [reply(2, 'New management message')], has_more: true},
          {replies: [reply(3, 'Another management message')], has_more: false})
        chat.render()

        chat.refresh()
        assert.ok(text(chat.render()).includes('Original message'))
        await flush()

        assert.equal(chat.requests.length, 2)
        assert.equal(chat.requests[0].url, '/tickets/7/replies?after_id=1')
        assert.equal(chat.requests[1].url, '/tickets/7/replies?after_id=2')
        assert.ok(text(chat.render()).includes('New management message'))
        assert.ok(text(chat.render()).includes('Another management message'))
        assert.equal(chat.form.data.content, 'Unsent draft')
        const earlier = createThread(2)
        earlier.render()
        earlier.refresh()
        await flush()
        assert.equal(earlier.requests.length, 0)
        JS);
    }

    public function test_sending_a_message_uses_json_and_updates_the_thread_without_page_visits_or_duplicates(): void
    {
        $this->runScript(<<<'JS'
        const chat = createThread()
        chat.form.data.content = '  Owner reply  '
        chat.form.data.files = [new File(['attachment'], 'notice.pdf', {type: 'application/pdf'})]
        const composer = find(chat.render(), node => node.type === 'form')

        await composer.props.onSubmit({preventDefault() {}})

        assert.equal(chat.sent.length, 1)
        assert.equal(chat.sent[0].headers.Accept, 'application/json')
        assert.equal(chat.sent[0].headers['X-CSRF-TOKEN'], 'csrf-token')
        assert.equal(chat.sent[0].body.get('content'), 'Owner reply')
        assert.equal(chat.sent[0].body.get('files[]').name, 'notice.pdf')
        assert.equal(chat.form.data.content, '')
        assert.equal(chat.form.data.files.length, 0)
        assert.ok(text(chat.render()).includes('Owner reply'))
        chat.batches.push({replies: [reply(2, 'Owner reply')], has_more: false})
        chat.refresh()
        await flush()
        const messages = all(chat.render()).filter(node => node.type === 'article')
        assert.equal(messages.length, 2)
        JS);
    }

    public function test_failed_sends_preserve_the_message_and_attachments_for_retry(): void
    {
        $this->runScript(<<<'JS'
        const chat = createThread()
        chat.form.data.files = [new File(['attachment'], 'notice.pdf')]
        chat.sendResponse.status = 422
        chat.sendResponse.payload = {errors: {content: ['This ticket is closed and cannot receive replies.']}}
        const composer = find(chat.render(), node => node.type === 'form')

        await composer.props.onSubmit({preventDefault() {}})

        assert.equal(chat.form.data.content, 'Unsent draft')
        assert.equal(chat.form.data.files.length, 1)
        assert.equal(chat.form.errors.content, 'This ticket is closed and cannot receive replies.')
        assert.equal(find(chat.render(), node => node.type === 'form').props['aria-busy'], false)
        assert.ok(text(chat.render()).includes('Original message'))
        JS);
    }

    public function test_terminal_status_updates_replace_the_composer_with_a_read_only_notice(): void
    {
        $this->runScript(<<<'JS'
        for (const status of ['Resolved', 'Closed']) {
          const chat = createThread()
          assert.ok(find(chat.render(), node => node.type === 'form'))
          chat.batches.push({ticket: {id: 7, status, can_reply: false}, replies: [], has_more: false})

          chat.refresh()
          await flush()

          const tree = chat.render()
          assert.equal(find(tree, node => node.type === 'form'), undefined)
          assert.ok(text(tree).includes('This request no longer accepts replies'))
          assert.ok(text(tree).includes('Original message'))
          assert.equal(chat.form.data.content, 'Unsent draft')
          assert.equal(chat.sent.length, 0)
        }
        JS);
    }

    private function runScript(string $assertions): void
    {
        $harness = <<<'JS'
        import assert from 'node:assert/strict'
        import {readFileSync} from 'node:fs'
        import {createRequire} from 'node:module'
        import ts from 'typescript'
        const require = createRequire(import.meta.url)
        function evaluate(filename, modules) {
          const module = {exports: {}}
          const code = ts.transpileModule(readFileSync(filename, 'utf8'), {
            compilerOptions: {module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022,
              jsx: ts.JsxEmit.ReactJSX, esModuleInterop: true},
          }).outputText
          new Function('require', 'exports', code)(name => modules[name] ?? require(name), module.exports)
          return module.exports
        }
        const reply = (id, content) => ({id, content, author: 'Unit owner', created_at: '2026-11-16T02:00:00Z', uploads: []})
        const flush = () => new Promise(setImmediate)
        function all(node) {
          if (Array.isArray(node)) return node.flatMap(all)
          return node && typeof node === 'object' ? [node, ...all(node.props?.children)] : []
        }
        const find = (tree, predicate) => all(tree).find(predicate)
        function text(node) {
          if (Array.isArray(node)) return node.map(text).join(' ')
          if (node && typeof node === 'object') return text(node.props?.children)
          return typeof node === 'string' ? node : ''
        }
        function createThread(lastPage = 1) {
          const states = [], refs = [], effectDeps = [], cleanups = [], effects = []
          let stateIndex, refIndex, effectIndex, refresh
          const requests = [], batches = [], sent = []
          const data = {ticket: {id: 7, status: 'Open', can_reply: true},
            replies: {data: [reply(1, 'Original message')], current_page: 1, last_page: lastPage}, uploads: []}
          const form = {data: {content: 'Unsent draft', files: []}, errors: {},
            clearErrors() {for (const key of Object.keys(this.errors)) delete this.errors[key]},
            setError(field, message) {this.errors[field] = message},
            reset() {this.data.content = ''; this.data.files = []},
            post() {throw new Error('Chat sends must not make an Inertia visit')},
          }
          const react = {
            useState(initial) {
              const index = stateIndex++
              if (!(index in states)) states[index] = typeof initial === 'function' ? initial() : initial
              return [states[index], value => {states[index] = typeof value === 'function' ? value(states[index]) : value}]
            },
            useRef(initial) {return refs[refIndex++] ??= {current: initial}},
            useEffect(callback, deps) {
              const index = effectIndex++
              if (!effectDeps[index] || deps.some((dep, i) => dep !== effectDeps[index][i])) {
                effects.push(() => {cleanups[index]?.(); cleanups[index] = callback(); effectDeps[index] = deps})
              }
            },
          }
          globalThis.window = {matchMedia: () => ({matches: false, addEventListener() {}, removeEventListener() {}})}
          globalThis.document = {querySelector: () => ({content: 'csrf-token'})}
          globalThis.requestAnimationFrame = callback => callback()
          globalThis.fetch = async (url, options) => {
            requests.push({url, options})
            const payload = batches.shift() ?? {replies: [], has_more: false}
            return {ok: true, json: async () => ({ticket: data.ticket, ...payload})}
          }
          const sendResponse = {status: 201, payload: {reply: reply(2, 'Owner reply')}}
          globalThis.XMLHttpRequest = class {
            upload = {}; headers = {}
            open(method, url) {this.method = method; this.url = url}
            setRequestHeader(name, value) {this.headers[name] = value}
            send(body) {
              sent.push({url: this.url, headers: this.headers, body})
              this.upload.onprogress?.({lengthComputable: true, loaded: 5, total: 10})
              this.status = sendResponse.status
              this.responseText = JSON.stringify(sendResponse.payload)
              this.onload()
            }
          }
          const {default: TicketThread} = evaluate('resources/js/pages/ticket-thread.tsx', {
            react,
            '@inertiajs/react': {Link: () => null, useForm: () => form,
              router: {get() {throw new Error('Incoming messages must not make an Inertia visit')}}},
            '@/hooks/use-ticket-chat': {useTicketChat: (_, callback) => {refresh = callback}},
            '@/components/portal-ui': {Badge: () => null, Errors: () => null, date: () => ''},
            'lucide-react': new Proxy({}, {get: () => () => null}),
          })
          const render = () => {
            stateIndex = 0; refIndex = 0; effectIndex = 0
            const tree = TicketThread({data})
            effects.splice(0).forEach(effect => effect())
            return tree
          }
          return {render, form, requests, batches, sent, sendResponse, refresh: () => refresh()}
        }
        JS;
        $process = new Process(['node', '--input-type=module'], base_path());
        $process->setInput($harness."\n".$assertions);
        $process->run();

        $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
    }
}
