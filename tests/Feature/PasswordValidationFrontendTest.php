<?php

namespace Tests\Feature;

use Symfony\Component\Process\Process;
use Tests\TestCase;

class PasswordValidationFrontendTest extends TestCase
{
    public function test_password_validation_covers_confirmation_reuse_and_unicode_characters(): void
    {
        $this->runScript(<<<'JS'
        const values = password => ({current_password: 'OldOwner123', password, password_confirmation: password})
        for (const password of ['', 'Abc1234', 'lowercase123', 'UPPERCASE123', 'NoNumbersHere', 'Aa1😀😀']) {
          assert.ok(validatePassword(values(password), true).password, password)
        }
        for (const password of ['Abcdefg1', 'Äbcdefg٢', 'NewOwner123']) {
          assert.deepEqual(validatePassword(values(password), true), {})
        }
        assert.ok(validatePassword(values('OldOwner123'), true).password)
        assert.deepEqual(validatePassword(values('OldOwner123')), {})
        assert.ok(validatePassword({...values('NewOwner123'), current_password: ''}, true).current_password)
        assert.ok(validatePassword({...values('NewOwner123'), password_confirmation: 'Different123'}).password_confirmation)
        assert.ok(validatePassword({...values('NewOwner123'), password_confirmation: ''}).password_confirmation)
        JS);
    }

    public function test_requirements_and_confirmation_feedback_update_while_typing(): void
    {
        $this->runScript(<<<'JS'
        const values = {current_password: 'OldOwner123', password: 'lowercase123', password_confirmation: 'Other123'}
        const render = () => PasswordFields({values, errors: {}, requireCurrentPassword: true,
          onChange: (field, value) => {values[field] = value}})
        let tree = render()
        const requirements = all(tree).filter(node => node.type === 'li')
        assert.equal(requirements.length, 5)
        assert.equal(requirements.filter(node => node.props.className === 'is-met').length, 4)
        assert.ok(text(tree).includes('Passwords do not match.'))
        const newPassword = all(tree).find(node => node.type === Input && node.props.id.endsWith('-new'))
        newPassword.props.onChange({target: {value: 'NewOwner123'}})
        tree = render()
        assert.ok(all(tree).filter(node => node.type === 'li').every(node => node.props.className === 'is-met'))
        const confirmation = all(tree).find(node => node.type === Input && node.props.id.endsWith('-confirmation'))
        confirmation.props.onChange({target: {value: 'NewOwner123'}})
        tree = render()
        assert.ok(text(tree).includes('Passwords match.'))
        assert.equal(all(tree).find(node => node.type === Input && node.props.id.endsWith('-confirmation')).props['aria-invalid'], false)
        newPassword.props.onChange({target: {value: 'AnotherOwner123'}})
        assert.ok(text(render()).includes('Passwords do not match.'))
        JS);
    }

    public function test_all_password_setting_forms_block_invalid_requests_and_keep_values_on_server_errors(): void
    {
        $this->runScript(<<<'JS'
        for (const mode of ['change-password', 'reset', 'activate', 'profile']) {
          const form = createForm({email: 'owner@example.com', current_password: 'OldOwner123', password: 'lowercase123',
            password_confirmation: 'lowercase123', token: 'token', owner_reference: '1', accepted: false})
          const render = createPage(mode, form)
          const submit = () => find(render(), node => node.type === 'form' && (mode !== 'profile' || all(node).some(child => child.type === PasswordFields)))
          assert.equal(find(submit(), node => node.type === Button).props.disabled, true, mode)
          submit().props.onSubmit({preventDefault() {}})
          assert.equal(form.requests.length, 0, mode)
          const fields = find(render(), node => node.type === PasswordFields)
          fields.props.onChange('password', 'NewOwner123')
          assert.equal(find(submit(), node => node.type === Button).props.disabled, true, mode)
          fields.props.onChange('password_confirmation', 'NewOwner123')
          if (mode === 'reset' || mode === 'activate') fields.props.onChange('current_password', '')
          assert.equal(find(submit(), node => node.type === Button).props.disabled, false, mode)
          submit().props.onSubmit({preventDefault() {}})
          assert.equal(form.requests.length, 1, mode)
          const request = form.requests[0]
          assert.equal(request.method, mode === 'profile' || mode === 'change-password' ? 'put' : 'post')
          assert.equal(request.options.onFinish, undefined)
          form.setError({current_password: 'Your current password is incorrect.'})
          assert.equal(form.data.password, 'NewOwner123', mode)
          assert.equal(form.data.password_confirmation, 'NewOwner123', mode)
          request.options.onSuccess()
          assert.equal(form.data.password, '', mode)
          assert.equal(form.data.password_confirmation, '', mode)
        }
        JS);
    }

    public function test_sign_in_does_not_apply_new_password_requirements_to_existing_passwords(): void
    {
        $this->runScript(<<<'JS'
        const form = createForm({email: 'owner@example.com', current_password: '', password: 'legacy',
          password_confirmation: '', owner_reference: '', token: '', accepted: false})
        const render = createPage('login', form)
        const tree = render()
        assert.equal(find(tree, node => node.type === PasswordFields), undefined)
        assert.equal(find(tree, node => node.type === Button).props.disabled, false)
        find(tree, node => node.type === 'form').props.onSubmit({preventDefault() {}})
        assert.equal(form.requests.length, 1)
        assert.equal(form.requests[0].url, '/login')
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
        const icons = new Proxy({}, {get: () => () => null})
        function evaluate(filename, modules = {}) {
          const module = {exports: {}}
          const code = ts.transpileModule(readFileSync(filename, 'utf8'), {
            compilerOptions: {module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022,
              jsx: ts.JsxEmit.ReactJSX, esModuleInterop: true},
          }).outputText
          new Function('require', 'exports', code)(name => modules[name] ?? (name === 'lucide-react' ? icons : require(name)), module.exports)
          return module.exports
        }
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
        const validation = evaluate('resources/js/lib/password-validation.ts')
        const {validatePassword} = validation
        const Input = () => null, Button = () => null
        const {PasswordFields} = evaluate('resources/js/components/password-fields.tsx', {
          react: {useId: () => 'password-test'}, '@/components/ui/input': {Input}, '@/lib/password-validation': validation,
        })
        function createForm(data) {
          return {data, errors: {}, processing: false, requests: [],
            setData(field, value) {this.data[field] = value},
            setError(errors) {Object.assign(this.errors, errors)},
            clearErrors(...fields) {fields.forEach(field => delete this.errors[field])},
            reset(...fields) {(fields.length ? fields : Object.keys(this.data)).forEach(field => {this.data[field] = ''})},
            post(url, options) {this.requests.push({method: 'post', url, options})},
            put(url, options) {this.requests.push({method: 'put', url, options})},
          }
        }
        function createPage(mode, form) {
          globalThis.location = {search: ''}
          const modules = {
            '@inertiajs/react': {Head: () => null, Link: () => null, router: {}, usePage: () => ({props: {}}),
              useForm: initial => mode !== 'profile' || 'current_password' in initial ? form : createForm(initial)},
            '@/components/ui/input': {Input}, '@/components/ui/button': {Button},
            '@/components/password-fields': {PasswordFields}, '@/lib/password-validation': validation,
            '@/components/portal-ui': {Errors: () => null, Heading: () => null, Section: () => null,
              Attachments: () => null, Pagination: () => null, date: () => ''},
          }
          const {default: Page} = evaluate('resources/js/pages/' + (mode === 'profile' ? 'profile' : 'auth') + '.tsx', modules)
          return () => Page(mode === 'profile' ? {data: {profile: {}, documents: {data: []}}} : {mode, action: '/reset'})
        }
        JS;
        $process = new Process(['node', '--input-type=module'], base_path());
        $process->setInput($harness."\n".$assertions);
        $process->run();

        $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
    }
}
