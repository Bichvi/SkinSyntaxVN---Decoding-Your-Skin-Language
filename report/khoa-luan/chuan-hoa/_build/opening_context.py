"""Opening context for the actor's first action in a use-case specification."""


def first_action(spec, action=None):
    location=spec['page']
    if spec['n']==1:
        location='giao diện trang Đăng ký tài khoản'
    elif location.startswith(('trang ', 'danh sách ', 'dashboard ')):
        location='giao diện '+location
    elif location.startswith('một giao diện '):
        location=location.removeprefix('một ')
    action=(action or spec['flow'][0][1]).strip()
    if action.startswith('Ở '):
        action=action.split(', ',1)[1]
        actor=spec['actor'].lower() if ',' not in spec['actor'] else 'người dùng'
        if action.startswith(actor+' '):
            action=action[len(actor)+1:]
    return f'Ở {location}, {action[0].lower()+action[1:]}'
