import axios from 'axios';

import MembershipClient from 'Clients/MembershipClient';
import StatisticsClient from 'Clients/StatisticsClient';
import AxiosService from './AxiosService';
import AlertService from './AlertService';

jest.mock('axios', () => ({
    get: jest.fn(),
    post: jest.fn(),
}));
jest.mock('Services/AlertService', () => ({
    rememberAlert: jest.fn(),
    showAlert: jest.fn(),
}));

describe('AxiosService', () => {
    beforeEach(() => {
        jest.clearAllMocks();
        window.fapi_member_admin = {};
    });

    test('reads the current REST nonce when sending a request', async () => {
        const service = new AxiosService();
        window.fapi_member_admin.nonce = 'fresh-nonce';
        axios.get.mockResolvedValue({data: {}});

        await service.getRequest('/test');

        expect(axios.get).toHaveBeenCalledWith(
            '/test',
            expect.objectContaining({
                headers: expect.objectContaining({
                    'X-WP-Nonce': 'fresh-nonce',
                }),
            }),
        );
    });

    test('treats an empty REST body as a missing activity or unlock date', async () => {
        axios.post.mockResolvedValue({data: ''});

        await expect(new StatisticsClient().getLastActivityForUser(7)).resolves.toBeNull();
        await expect(new MembershipClient().getUnlockDate(2, 7, null)).resolves.toBeNull();
    });

    test('normalizes only empty bodies and preserves zero and false', async () => {
        const service = new AxiosService();
        axios.get.mockResolvedValueOnce({data: ''}).mockResolvedValueOnce({data: 0});
        axios.post.mockResolvedValueOnce({data: false});

        await expect(service.getRequest('/test')).resolves.toBeNull();
        await expect(service.getRequest('/test')).resolves.toBe(0);
        await expect(service.postRequest('/test', {})).resolves.toBe(false);
    });

    test('rejects when the HTTP request fails', async () => {
        const service = new AxiosService();
        const error = {
            response: {
                data: {
                    data: {
                        alert: {
                            type: 'error',
                            message: 'Import selhal.',
                        },
                    },
                },
            },
        };
        axios.post.mockRejectedValue(error);

        await expect(service.postRequest('/test', {})).rejects.toBe(error);
        expect(AlertService.rememberAlert).toHaveBeenCalledWith('Import selhal.', 'error');
    });
});
