"""Deploy one verified commit and check the services used by the demo."""

import argparse
import json
import os
import re
import sys
import time
from urllib.error import HTTPError, URLError
from urllib.parse import quote, urlsplit
from urllib.request import HTTPRedirectHandler, Request, build_opener


class DeploymentError(RuntimeError):
    pass


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


OPENER = build_opener(NoRedirect())


def value(name):
    result = os.environ.get(name, '')
    if not result.strip():
        raise DeploymentError(f'Missing configuration: {name}')
    return result


def origin(name, allow_loopback=False):
    address = value(name).rstrip('/')
    parsed = urlsplit(address)
    allowed = parsed.scheme == 'https' or (
        allow_loopback and parsed.scheme == 'http' and parsed.hostname == '127.0.0.1'
    )
    if not allowed or not parsed.hostname or parsed.username or parsed.password or parsed.path or parsed.query or parsed.fragment:
        raise DeploymentError(f'{name} must be a bare HTTPS origin')
    return address


def request(url, label, *, headers=None, payload=None, method=None, expected=(200,), as_json=True):
    headers = {'Accept': 'application/json', **(headers or {})}
    body = None
    if payload is not None:
        headers['Content-Type'] = 'application/json'
        body = json.dumps(payload).encode()
    try:
        with OPENER.open(Request(url, data=body, headers=headers, method=method), timeout=20) as response:
            if response.status not in expected:
                raise DeploymentError(f'{label}: unexpected HTTP {response.status}')
            return json.load(response) if as_json else response.headers
    except HTTPError as error:
        raise DeploymentError(f'{label}: HTTP {error.code}') from None
    except (URLError, TimeoutError):
        raise DeploymentError(f'{label}: connection failed or timed out') from None
    except ValueError:
        raise DeploymentError(f'{label}: invalid JSON response') from None


def git_sha():
    sha = value('GITHUB_SHA')
    if not re.fullmatch('[0-9a-f]{40}', sha):
        raise DeploymentError('GITHUB_SHA must be a full commit SHA')
    return sha


def validate_release():
    for name in ('RENDER_API_KEY', 'RENDER_SERVICE_ID', 'VERCEL_TOKEN', 'VERCEL_ORG_ID',
                 'VERCEL_PROJECT_ID', 'SMOKE_LOGIN', 'SMOKE_PASSWORD'):
        value(name)
    origin('STAGING_API_ORIGIN')
    origin('STAGING_WEB_ORIGIN')
    git_sha()


def deploy_render():
    commit = git_sha()
    service = quote(value('RENDER_SERVICE_ID'), safe='')
    deploys = f'https://api.render.com/v1/services/{service}/deploys'
    headers = {'Authorization': f'Bearer {value("RENDER_API_KEY")}'}
    release = request(deploys, 'Trigger Render deploy', headers=headers,
                      payload={'commitId': commit}, expected=(200, 201, 202))
    deploy_id = release.get('id')
    if not isinstance(deploy_id, str) or not re.fullmatch(r'dep-[a-zA-Z0-9-]+', deploy_id):
        raise DeploymentError('Render did not return a deploy ID')

    print(f'Render deploy {deploy_id} for commit {commit}', flush=True)
    deadline = time.monotonic() + 1200
    previous_status = None
    while time.monotonic() < deadline:
        detail = request(f'{deploys}/{deploy_id}', 'Read Render deploy', headers=headers)
        status = detail.get('status')
        if status != previous_status:
            print(f'Render deploy status: {status}', flush=True)
            previous_status = status
        if status == 'live':
            if (detail.get('commit') or {}).get('id') != commit:
                raise DeploymentError('Render did not report the requested Git commit')
            return
        if status in ('canceled', 'deactivated') or (isinstance(status, str) and status.endswith('_failed')):
            raise DeploymentError(f'Render deploy ended with status {status}. See the Render deploy log.')
        time.sleep(10)
    raise DeploymentError('Timed out waiting for Render deploy. Check the deploy before retrying.')


def wait_for_health(base):
    deadline = time.monotonic() + 120
    while True:
        try:
            request(f'{base}/up', 'Laravel health', as_json=False)
            return
        except DeploymentError:
            if time.monotonic() >= deadline:
                raise
            time.sleep(3)


def check_api(local):
    base = origin('STAGING_API_ORIGIN', allow_loopback=local)
    frontend = origin('STAGING_WEB_ORIGIN')
    api = f'{base}/api/v1'
    wait_for_health(base)
    request(f'{base}/', 'Laravel homepage', as_json=False)

    cors = request(f'{api}/auth/login', 'CORS preflight', method='OPTIONS', expected=(200, 204), as_json=False,
                   headers={'Origin': frontend, 'Access-Control-Request-Method': 'POST',
                            'Access-Control-Request-Headers': 'content-type,authorization'})
    if cors.get('Access-Control-Allow-Origin') != frontend:
        raise DeploymentError('Laravel CORS does not allow the Vercel origin. Check FRONTEND_URL on Render.')

    session = request(f'{api}/auth/login', 'Smoke login', headers={'Origin': frontend},
                      payload={'login': value('SMOKE_LOGIN'), 'password': value('SMOKE_PASSWORD')})['data']
    headers = {'Origin': frontend, 'Authorization': f'Bearer {session["accessToken"]}'}
    try:
        user = request(f'{api}/auth/me', 'Read smoke profile', headers=headers)['data']
        if user['id'] != session['user']['id']:
            raise DeploymentError('Smoke profile does not match the signed-in user')
        request(f'{api}/tickets?size=1', 'Read ticket list', headers=headers)
        answer = request(f'{api}/assistant/answers', 'Search RAG VPN sample', headers=headers,
                         payload={'question': 'VPN báo lỗi 809 trên Windows 11'})['data']
        if answer.get('mode') != 'search' or answer.get('outcome') != 'answered' or not answer.get('sources'):
            raise DeploymentError('RAG smoke test did not return a cited VPN answer. Check the seeded knowledge and index.')
    finally:
        request(f'{api}/auth/logout', 'Revoke smoke session', headers=headers,
                payload={'refreshToken': session['refreshToken']})
    print('API smoke passed: health, homepage, CORS, sign-in, profile, ticket list and sourced RAG answer.', flush=True)


def check_frontend():
    frontend = origin('STAGING_WEB_ORIGIN')
    commit = git_sha()
    deadline = time.monotonic() + 90
    while True:
        try:
            release = request(f'{frontend}/release.json?sha={commit}', 'Read Vercel release')
            if release.get('commit') != commit:
                raise DeploymentError('The Vercel demo origin does not yet serve the promoted SHA')
            request(frontend, 'Read Vercel homepage', as_json=False)
            print(f'Vercel demo serves commit {commit} at {frontend}', flush=True)
            return
        except DeploymentError:
            if time.monotonic() >= deadline:
                raise
            time.sleep(3)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('command', choices=('validate', 'render', 'api', 'frontend'))
    parser.add_argument('--local', action='store_true', help='Allow HTTP on 127.0.0.1 for the container smoke test')
    args = parser.parse_args()
    try:
        if args.command == 'api':
            check_api(args.local)
        else:
            {'validate': validate_release, 'render': deploy_render, 'frontend': check_frontend}[args.command]()
    except DeploymentError as error:
        print(f'Deployment check failed: {error}', file=sys.stderr)
        return 1
    except (KeyError, TypeError, AttributeError):
        print('Deployment check failed: unexpected API response format', file=sys.stderr)
        return 1
    return 0


if __name__ == '__main__':
    sys.exit(main())
