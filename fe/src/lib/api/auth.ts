import axios from '../axios';

interface LoginResponse {
  success: boolean;
  message: string;
  data: {
    user: {
      id: number;
      name: string;
      email: string;
      role: 'admin' | 'user';
      no_hp?: string;
      departemen?: string;
      avatar?: string;
      photo_url?: string;
    };
    token: string;
  };
}

export const login = async (email: string, password: string): Promise<LoginResponse> => {
  try {
    const response = await axios.post('/login', { email, password });

    if (response.data.success && response.data.data?.token) {
      localStorage.setItem('token', response.data.data.token);
      localStorage.setItem('user', JSON.stringify(response.data.data.user));
    }

    return response.data;
  } catch (error: any) {
    console.error('Login error detail:', error);
    if (error.response) {
      console.error('Response data:', error.response.data);
      console.error('Response status:', error.response.status);
      throw error.response.data;
    } else if (error.request) {
      console.error('No response from server:', error.request);
      throw {
        success: false,
        message: 'Network Error - Pastikan backend berjalan',
      };
    } else {
      console.error('Error:', error.message);
      throw {
        success: false,
        message: 'Terjadi kesalahan: ' + error.message,
      };
    }
  }
};

/** Exchange the one-time token from the InTes portal for a session. */
export const ssoLogin = async (ssoToken: string, appId?: string | null): Promise<LoginResponse> => {
  const response = await axios.post('/sso/login', { ssoToken, appId: appId || undefined });
  return response.data;
};

/** Keep the session where the app reads it: localStorage for API calls, a cookie for the middleware. */
export const storeSession = (data: LoginResponse['data']) => {
  localStorage.setItem('token', data.token);
  localStorage.setItem('user', JSON.stringify(data.user));
  document.cookie = `token=${data.token}; path=/; max-age=86400; SameSite=Lax`;
};

export const logout = async () => {
  try {
    const token = localStorage.getItem('token');
    if (token) {
      await axios.post('/logout');
    }
  } catch (error) {
    console.error('Logout error:', error);
  } finally {
    localStorage.removeItem('token');
    localStorage.removeItem('user');
  }
};

export const getUser = async () => {
  try {
    const response = await axios.get('/user');
    return response.data;
  } catch (error) {
    console.error('Get user error:', error);
    throw error;
  }
};

export const getCurrentUser = () => {
  try {
    const userStr = localStorage.getItem('user');
    if (userStr) {
      return JSON.parse(userStr);
    }
    return null;
  } catch {
    return null;
  }
};

export const isAuthenticated = () => {
  return !!localStorage.getItem('token');
};

export const changePassword = async (payload: any) => {
  const response = await axios.post('/change-password', payload);
  return response.data;
};

export const changeEmail = async (payload: any) => {
  const response = await axios.post('/change-email', payload);
  return response.data;
};
